<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Pushery\LegalConsent\Support\AffectedSubjectResolver;
use Pushery\LegalConsent\Support\LedgerBoundaryCensus;
use Pushery\LegalConsent\Support\LedgerChainRepair;
use Pushery\LegalConsent\Support\LedgerHashChain;
use Pushery\LegalConsent\Support\LedgerRecordMacs;
use Pushery\LegalConsent\Support\LedgerRootBoundary;
use Pushery\LegalConsent\Support\SubjectTypes;
use Pushery\LegalConsent\Support\TableLookup;
use stdClass;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Verify the optional tamper-evidence hash chain (config `tamper_evidence`). Streams the
 * chained rows once, grouped by subject_token in id order, and checks each row's stored
 * `prev_record_hash` against the recomputed hash of its predecessor. Any edit, deletion,
 * insertion, or reorder within a subject's chain surfaces as a break; a non-zero exit
 * lets CI / a scheduled audit fail loudly.
 *
 * Reads raw rows (DB::table, not the Eloquent model) so the canonical form matches exactly
 * what the writer hashed — casts would change the representation and yield false breaks.
 */
#[AsCommand(name: 'legal-consent:verify-ledger')]
final class VerifyLedgerCommand extends Command
{
    /** Chained rows per keyset page. */
    private const int PAGE = 1000;

    /** Breaks the report names one by one. The rest are counted. */
    private const int NAMED_BREAKS = 20;

    /** Chain tails per mac lookup: as many ids as one statement binds, so a batch is one query. */
    private const int TAIL_BATCH = LedgerChainRepair::MAX_BOUND_PARAMETERS;

    /** Every break this run found, named or not. */
    private int $breakCount = 0;

    /**
     * The first {@see NAMED_BREAKS} breaks, in the order they were found.
     *
     * @var list<string>
     */
    private array $namedBreaks = [];

    protected $signature = 'legal-consent:verify-ledger';

    protected $description = 'Verify the tamper-evidence hash chain of the consent ledger.';

    public function handle(): int
    {
        if (! filter_var(config('legal-consent.tamper_evidence', false), FILTER_VALIDATE_BOOL)) {
            $this->warn('tamper_evidence is disabled — nothing to verify.');

            return self::SUCCESS;
        }

        DB::disableQueryLog();

        $chain = new LedgerHashChain;
        $genesis = LedgerHashChain::genesis();

        $currentToken = null;
        $expectedPrev = $genesis;
        $subjects = 0;
        $rows = 0;

        // Reset per run: the console resolves a command once and reuses it for every call in the
        // process.
        $this->breakCount = 0;
        $this->namedBreaks = [];

        // The boundary is checked before a single ledger row is read, and it is checked at all
        // because a boundary an attacker can raise exempts whatever they put below it. Recomputing
        // its MAC needs the secret, so a moved boundary is a break rather than a loophole.
        //
        // It doubles as the key's identity: if this fails on an untouched database, the secret this
        // environment holds is not the one the ledger was written with. That is worth knowing
        // first, because the alternative is reading it off a break list that looks like tampering.
        $boundary = $this->rootBoundary();

        if ($boundary instanceof LedgerRootBoundary && ! hash_equals($boundary->proof, $chain->boundaryProof($boundary->id))) {
            $this->recordBreak("chain-root boundary marker #{$boundary->id}: proof does not verify — the marker was altered, or this environment holds a different tamper_evidence_key");
        }

        // The second marker, read for the same reason and checked the same way: a boundary an
        // attacker can raise exempts whatever they put below it.
        $macs = new LedgerRecordMacs($chain);
        $macBoundary = $macs->boundary();

        if ($macBoundary instanceof LedgerRootBoundary && ! hash_equals($macBoundary->proof, $macs->boundaryProof($macBoundary->id))) {
            $this->recordBreak("record-mac boundary marker #{$macBoundary->id}: proof does not verify — the marker was altered, or this environment holds a different tamper_evidence_key");
        }

        // A marker that is gone while the evidence it bounds exists was deleted: the package writes
        // each marker before the first root proof and the first mac, and no longer stamps one again
        // once evidence exists, since a new one would sit above every row written since and exempt
        // what was slipped in among them. Missing, it can only mean that somebody removed it.
        $rootRemoved = $chain->rootBoundaryRemoved();
        $macRemoved = $macs->boundaryRemoved();

        if ($rootRemoved) {
            $this->recordBreak('chain-root boundary marker is missing although rows carry root proofs — it was deleted, and the rows it bounded can no longer be told from rows added since');
        }

        if ($macRemoved) {
            $this->recordBreak('record-mac boundary marker is missing although macs were recorded — it was deleted, and the rows it bounded can no longer be told from rows added since');
        }

        // The rows below a boundary are exempt because they were there when it was stamped, and an
        // id is chosen by whoever inserts. The census says how many there were: lawful work only
        // ever removes rows there or rewrites them under their own ids, so more than it names were
        // inserted there. And the package never writes an id below 1.
        $census = new LedgerBoundaryCensus($chain);

        foreach ([LedgerHashChain::ROOT_BOUNDARY_MARKER => 'chain-root', LedgerRecordMacs::BOUNDARY_MARKER => 'record-mac'] as $marker => $label) {
            foreach ($census->breaks($marker, $label) as $break) {
                $this->recordBreak($break);
            }
        }

        foreach ($census->impossibleIds() as $break) {
            $this->recordBreak($break);
        }

        // The tail of each chain — the only row a mac has anything to say about, and the reason is
        // arithmetic rather than economy. For every row that has a successor, the successor's
        // stored `prev_record_hash` is already a copy of that row's hash, so the walk below
        // compares it on every single row. The last row of a chain is the one with no successor,
        // and it is exactly the row this whole feature exists for.
        //
        // Collected as (id => the hash the row must still produce) and looked up a batch at a time,
        // so the mac lookup costs one query per batch rather than one per row, and the walk holds
        // one batch at most, however many chains the ledger has.
        $tailId = null;
        /** @var array<int, string> $tails */
        $tails = [];

        foreach ($this->chainedRows() as $row) {
            $rows++;

            if ($row->subject_token !== $currentToken) {
                // The previous token's walk is finished, so whatever row it ended on is its tail.
                if ($tailId !== null) {
                    $tails[$tailId] = $expectedPrev;

                    if (count($tails) === self::TAIL_BATCH) {
                        $this->recordMacBreaks($macs, $tails, $macBoundary);
                        $tails = [];
                    }
                }

                $currentToken = $row->subject_token;
                $expectedPrev = $genesis;
                $tailId = null;
                $subjects++;

                // The row that opens a chain is the one the constant root cannot vouch for: it has
                // no predecessor whose hash it must reproduce, and being potentially the only row
                // of its chain, nothing later compares against it either. That is the whole of the
                // forgery — one INSERT for a fresh token pointing at 64 public zeros.
                //
                // Only above the boundary, and only when keyed. Below it a missing proof is
                // history and cannot be anything else; unkeyed there is no secret, so demanding a
                // proof would fail every honest install for a guarantee it never bought.
                foreach ($this->rootProofBreak($chain, $row, $boundary) as $break) {
                    $this->recordBreak($break);
                }
            }

            // The '' fallback is never taken: chainedRows() reads only rows whose
            // prev_record_hash is not null, and the column is a string, so it is never taken.
            $stored = is_string($row->prev_record_hash ?? null) ? $row->prev_record_hash : '';

            if ($stored !== $expectedPrev) {
                $reason = $expectedPrev === $genesis
                    ? 'chain does not start at genesis (a prior row may have been removed)'
                    : 'link does not match the previous row (edit, deletion, insertion, or reorder)';
                $rowId = is_int($row->id) || is_string($row->id) ? $row->id : '?';
                $token = is_string($row->subject_token) ? $row->subject_token : '?';
                $this->recordBreak("subject_token {$token}, row #{$rowId}: {$reason}");
            }

            $expectedPrev = $chain->hashRow($row);

            // The cast and the 0 fallback change nothing observable, for the same reason the
            // three other id reads in this file say so: `legal_consents.id` is a NOT NULL bigint,
            // so a driver hands back an int or a numeric string and never anything else. The cast
            // is what makes this key and {@see LedgerRecordMacs::newestFor()}'s key the same
            // value — two spellings of one id would silently look up nothing.
            $tailId = is_int($row->id) || is_string($row->id) ? (int) $row->id : 0;
        }

        // The last chain has no following token to close it, so its tail is closed here. Leaving
        // this out would exempt exactly one chain — whichever sorts last — from the check, which is
        // the shape of gap an attacker reads off the source of a public package.
        if ($tailId !== null) {
            $tails[$tailId] = $expectedPrev;
        }

        $this->recordMacBreaks($macs, $tails, $macBoundary);

        // A forged row inserted with prev_record_hash = NULL is skipped by the walk above (it
        // filters on whereNotNull) — so on its own it would read as "intact" while the gate counts
        // it as a valid consent. Once chaining has begun, though, every row the writer appends
        // carries a link, so a NULL-prev row with an id past the first chained row was never
        // written through the manager: it is a direct insert. Pre-feature rows have lower ids and
        // are legitimately unchained, so they are not flagged.
        $firstChainedId = DB::table('legal_consents')->whereNotNull('prev_record_hash')->min('id');
        // Seeded at 0 and only ever read as `> 0`, so a seed of -1 would read the same. A seed of 1
        // would not.
        $unprotected = 0;

        if ($firstChainedId !== null) {
            // Paged by id, so a ledger with many direct inserts is read a page at a time rather
            // than whole.
            $suspects = DB::table('legal_consents')
                ->select('id')
                ->whereNull('prev_record_hash')
                ->where('id', '>', $firstChainedId)
                ->lazyById(self::PAGE);

            foreach ($suspects as $suspect) {
                $rowId = is_int($suspect->id) || is_string($suspect->id) ? $suspect->id : '?';
                $this->recordBreak("row #{$rowId}: unchained row inserted after tamper-evidence began — a chained ledger has no unchained inserts (direct DB write?)");
            }

            $unprotected = DB::table('legal_consents')
                ->whereNull('prev_record_hash')
                ->where('id', '<=', $firstChainedId)
                ->count();
        }

        // The forged-chain check. The walk above groups by `subject_token` and restarts at genesis on
        // every new one — but the gate reads a subject by `subject_type` + `subject_id` and never
        // looks at the token at all. Those two different keys for one question are the hole: an
        // attacker who can INSERT invents a fresh token, links it to the public genesis constant, and
        // gets a self-consistent chain the walk happily verifies, while the gate counts the row as a
        // real holding. No re-chaining, so no secret needed — keying the hash cannot close this.
        //
        // What closes it is the invariant SubjectToken already intends but never enforced: one
        // subject has exactly one token (its docblock: "two tokens for one subject silently defeats
        // the whole point"). This check is structural, so it holds with or without a key, and it sees
        // rows that predate any of it.
        foreach ($this->tokenBindingBreaks() as $break) {
            $this->recordBreak($break);
        }

        // Hoisted above the branch because both outcomes need it. It used to be computed inside
        // the success arm only, which is why a failed run said nothing about the keying mode —
        // see below for why that silence is the expensive half.
        $keyed = is_string(config('legal-consent.tamper_evidence_key')) && config('legal-consent.tamper_evidence_key') !== '';

        // A check that did not run must not pass silently, and this is the one that can.
        //
        // rootBoundary() returns null when the marker is absent — an installation that never ran
        // migration 000024. Treating that as "boundary zero" would be worse (see rootBoundary():
        // it would demand a proof from every chain in a database the feature never reached), so
        // the null is right. What was wrong is that nothing said it.
        //
        // Without legal_ledger_markers, a fully fabricated chain (fresh token, genesis link, no
        // root proof, for a subject who never consented) verifies as "intact" and exits 0, under a
        // note promising that editing history requires the secret. The identical INSERT with the
        // table present is caught.
        //
        // Said on both outcomes, because a break list is exactly where an operator would otherwise
        // read the absence of this class as its absence in the data. Only when keyed: unkeyed the
        // check would not run anyway, and the note below already says that guarantee is weaker.
        // The same rule, for the other marker, and not limited to keyed installations — unlike the
        // root proof, a mac is recorded whether or not a secret exists, so its absence is a real
        // state to report either way. Said on both outcomes for the reason given above: a break
        // list is exactly where the absence of a check gets read as the absence of its findings.
        if (! $macBoundary instanceof LedgerRootBoundary && ! $macRemoved) {
            $this->warn('The record-mac boundary is NOT stamped, so the newest row of each chain was not checked: that row has no successor whose link covers it, and a replacement of it cannot be detected here. Not migrated yet: run the package migrations, and 000031 creates the table the macs are written to. Already migrated: running them again changes nothing; the first consent recorded after them stamps it, and every row already in the ledger then counts as history.');
        }

        if ($keyed && ! $boundary instanceof LedgerRootBoundary && ! $rootRemoved) {
            $this->warn('The chain-root boundary is NOT stamped, so the root-proof check did not run: a chain opened by a direct insert cannot be detected here. Not migrated yet: run the package migrations with the key set, and 000024 stamps it. Already migrated: running them again changes nothing; the first consent recorded with the key stamps it, and every row already in the ledger then counts as history.');
        }

        if ($this->breakCount === 0) {
            $this->info(OutputFormatter::escape("Ledger chain intact: verified {$rows} chained record(s) across {$subjects} subject(s)."));

            if ($unprotected > 0) {
                $this->warn(OutputFormatter::escape("{$unprotected} row(s) predate tamper-evidence and carry no chain link — unprotected, not a break."));
            }

            // Honesty: with no signed head, deleting a subject's newest row leaves nothing to
            // mismatch, so a tail truncation is not detectable here. Say so rather than let the
            // "intact" line imply a guarantee the chain does not give.
            // Conditional, because "the hash is unkeyed" is false output whenever a key is
            // configured.
            if ($keyed) {
                $this->line('Note: an intact chain proves no naive tampering and no re-chaining, not that the ledger is untampered. The hash is HMAC-keyed, so editing history requires the secret, and the newest row of each chain is covered by a mac recorded beside it. What remains is the head: it is unsigned, so a tail TRUNCATION leaves nothing to mismatch — a removed row and a row a lawful sweep removed look alike. Restrict INSERT on legal_consents to the application role, and notarize the head externally to close the rest.');
            } else {
                $this->line('Note: an intact chain proves no naive tampering, not that the ledger is untampered. The hash is unkeyed and the head unsigned, so an actor with table-write access can alter a row, re-chain its successors and record a fresh mac for the row they replaced — every value here is computable without a secret. Set legal-consent.tamper_evidence_key to close that path, and notarize the head externally for the tail truncation it leaves.');
            }

            return self::SUCCESS;
        }

        $this->error(sprintf('Ledger tamper check FAILED: %d break(s) across %d chained record(s).', $this->breakCount, $rows));

        foreach ($this->namedBreaks as $break) {
            $this->line(OutputFormatter::escape("  • {$break}"));
        }

        if ($this->breakCount > self::NAMED_BREAKS) {
            $this->line(sprintf('  … and %d more.', $this->breakCount - self::NAMED_BREAKS));
        }

        // A keyed run has two causes for this output and they demand opposite responses, so
        // saying "FAILED" without naming the mode sends the operator down one of them at random.
        // Real tampering is an incident; the wrong secret is a deployment mistake that has touched
        // no row. They are indistinguishable from the break list alone, because a key that does not
        // match reproduces none of the stored links — every chained row mismatches, which is also
        // what a rewritten history looks like.
        //
        // The shape separates them and costs nothing to state: a wrong key breaks every chained
        // row, tampering breaks the ones that were touched. That is the first thing to look at, so
        // it is the first thing this says.
        if ($keyed) {
            $this->line('The chain is HMAC-keyed, so a wrong, rotated or missing legal-consent.tamper_evidence_key produces this same output while no row has been touched. Compare the counts above: a key mismatch breaks EVERY chained record, tampering breaks only the records it reached. Confirm the secret this environment holds before treating this as an incident.');
        }

        return self::FAILURE;
    }

    /**
     * Counts a break, and keeps its text while the report still names breaks one by one.
     *
     * Every break is counted, because the summary and the key-mismatch hint compare that count
     * with the chained records. The text is kept for the first {@see NAMED_BREAKS} only, so the
     * memory a run needs does not grow with the breaks it finds: a wrong key breaks every chained
     * row, and the run has to get as far as the hint that says so.
     */
    private function recordBreak(string $break): void
    {
        $this->breakCount++;

        if (count($this->namedBreaks) < self::NAMED_BREAKS) {
            $this->namedBreaks[] = $break;
        }
    }

    /**
     * Every chained row, once, in (subject_token, id) order — keyset-paged over a pinned ledger.
     *
     * Two things were wrong with `->lazy()`, and only one of them was about speed. Laravel's
     * lazy() pages with `offset()` and `limit()`, which is LIMIT/OFFSET: page N makes the engine
     * sort and discard N*1000 rows before it yields its own, on a table this package expects to be
     * large.
     *
     * The other is a correctness bug, and it is not exotic. The ledger is append-only and takes
     * rows while this runs; a row whose subject_token sorts before the current window shifts the
     * offset by one, and the next page re-delivers a row the walk has already seen. Tokens are
     * UUIDs, so a concurrent append lands before the window about half the time. On the second
     * sighting the walk is still inside that token, so it compares the row's stored link against
     * the hash of the row itself and reports "link does not match the previous row (edit,
     * deletion, insertion, or reorder)" — a tamper alarm on an untouched ledger, from the one
     * command whose entire value is that an alarm means something.
     *
     * So: a strict `> (lastToken, lastId)` seek — the sort key is the group key, which is what
     * makes that resumable — plus a snapshot bound at the highest id present when the walk begins,
     * so a concurrent append is out of scope rather than merely out of order. The engine branch is
     * the one {@see AffectedSubjectResolver} already argues for:
     * PostgreSQL and SQLite range-scan the sargable row-value tuple, every other engine keeps the
     * portable OR/tie-break form.
     *
     * `select *` stays. The 18 columns {@see LedgerHashChain}
     * folds into a row hash include `user_agent` and `ui_wording_snapshot`; narrowing the list
     * would drop the verifier's own inputs to save three columns.
     *
     * @return iterable<int, stdClass>
     */
    private function chainedRows(): iterable
    {
        $highest = DB::table('legal_consents')->whereNotNull('prev_record_hash')->max('id');

        if (! is_numeric($highest)) {
            return;
        }

        $ceiling = $highest;

        $rowValueSeek = in_array(DB::connection()->getDriverName(), ['pgsql', 'sqlite'], true);

        $lastToken = null;
        $lastId = null;

        do {
            $query = DB::table('legal_consents')
                ->whereNotNull('prev_record_hash')
                ->whereNotNull('subject_token')
                ->where('id', '<=', $ceiling)
                ->orderBy('subject_token')
                ->orderBy('id')
                ->limit(self::PAGE);

            if ($lastToken !== null) {
                if ($rowValueSeek) {
                    $query->whereRowValues(['subject_token', 'id'], '>', [$lastToken, $lastId]);
                } else {
                    $query->where(function (QueryBuilder $seek) use ($lastToken, $lastId): void {
                        $seek->where('subject_token', '>', $lastToken)
                            ->orWhere(fn (QueryBuilder $tie): QueryBuilder => $tie->where('subject_token', $lastToken)->where('id', '>', $lastId));
                    });
                }
            }

            $page = $query->get();

            foreach ($page as $row) {
                yield $row;
            }

            // `$page->last()` is null only for an empty page, and the loop asks for another page
            // only after a full one, so a null here is a ledger whose chained rows are an exact
            // multiple of PAGE. Without the two checks that ledger would end the walk on a property
            // read of null, in the one command whose job is to report trouble rather than become
            // it. An empty ledger never gets this far: the generator returns before the first page.
            $last = $page->last();
            $lastToken = $last instanceof stdClass ? $last->subject_token : null;
            $lastId = $last instanceof stdClass ? $last->id : null;
        } while ($page->count() === self::PAGE);
    }

    /**
     * The recorded boundary between chains that predate key-bound roots and chains that do not,
     * or null when no marker exists (an installation that has not run migration 000024).
     *
     * A missing marker is not treated as "boundary zero". That reading would demand a root proof
     * from every chain in a database the feature never reached, turning an un-migrated install
     * into a wall of breaks — the shape of guard that gets switched off rather than read.
     */
    private function rootBoundary(): ?LedgerRootBoundary
    {
        if (! TableLookup::exists('legal_ledger_markers')) {
            return null;
        }

        $marker = DB::table('legal_ledger_markers')
            ->where('name', LedgerHashChain::ROOT_BOUNDARY_MARKER)
            ->first();

        if ($marker === null) {
            return null;
        }

        $id = $marker->boundary_id ?? null;
        $proof = $marker->proof ?? null;

        // Neither fallback is ever taken: boundary_id and proof are NOT NULL columns. The cast is
        // needed: through a connection that stringifies fetched values the id arrives as a string.
        return new LedgerRootBoundary(
            is_int($id) || is_string($id) ? (int) $id : 0,
            is_string($proof) ? $proof : '',
        );
    }

    /**
     * The break, if any, for the row that opens a chain.
     *
     * Returns a list rather than a nullable string so the caller reads the same whether the rule
     * applies or not — a `foreach` over an empty list says "nothing to report here" without a
     * second branch at the call site to get wrong.
     *
     * @return list<string>
     */
    private function rootProofBreak(LedgerHashChain $chain, stdClass $row, ?LedgerRootBoundary $boundary): array
    {
        // The '' fallback is never taken: the walk reads only rows whose
        // subject_token is not null, so it is never taken.
        $token = is_string($row->subject_token ?? null) ? $row->subject_token : '';
        $expected = $chain->rootProof($token);

        // Unkeyed, un-migrated, or a row from before the boundary: nothing is claimed and nothing
        // is checked. Each of the three is a state an honest installation is legitimately in.
        //
        // An empty token is not a fourth, and it used to be exempt here. That exemption was a way
        // around this whole check: one INSERT with subject_token = '' and a genesis link, for a
        // subject who never consented, verified as intact while the gate counted the row. Nothing
        // honest needs it, because the package never writes an empty token. PostgreSQL's uuid
        // column refuses '' on its own; SQLite and MySQL's char(36) store it.
        if ($expected === null || ! $boundary instanceof LedgerRootBoundary) {
            return [];
        }

        // The cast and the 0 fallback change nothing observable: an id always arrives as an int
        // or a string, so the fallback is never taken, and a numeric string compares with the
        // boundary and prints exactly as its int does.
        $rowId = is_int($row->id) || is_string($row->id) ? (int) $row->id : 0;

        if ($rowId <= $boundary->id) {
            return [];
        }

        $stored = is_string($row->root_proof ?? null) ? $row->root_proof : '';

        if (hash_equals($expected, $stored)) {
            return [];
        }

        $reason = $stored === ''
            ? 'chain opened after the boundary with no root proof — written by something other than this package, or by an actor without the key'
            : 'root proof does not verify — the opening row was not produced with this key';

        return ["subject_token {$token}, row #{$rowId}: {$reason}"];
    }

    /**
     * Counts the breaks of one batch of chain tails.
     *
     * @param  array<int, string>  $tails  id => the hash that row must still produce
     */
    private function recordMacBreaks(LedgerRecordMacs $macs, array $tails, ?LedgerRootBoundary $boundary): void
    {
        foreach ($this->macBreaks($macs, $tails, $boundary) as $break) {
            $this->recordBreak($break);
        }
    }

    /**
     * The breaks for a page of chain tails — the rows no successor witnesses.
     *
     * Two failures, and they are genuinely different findings rather than two wordings of one:
     *
     *  - a mac that does not match means the row's content or its link changed after it was
     *    recorded. That is the replacement this feature was built for.
     *  - No mac at all, on a row above the boundary, means the evidence was removed. Without this
     *    half, deleting the mac would be as good as forging it — an unwitnessed row is not
     *    checked, so the cheapest attack on a mac store is to delete from it.
     *
     * Below the boundary a missing mac is history and cannot be anything else: the first mac stamps
     * the boundary, so every row at or below it was written before a mac could exist. With no
     * boundary at all nothing is claimed, the absence check does not run, and {@see handle()} says
     * so out loud rather than letting silence read as a clean result.
     *
     * @param  array<int, string>  $tails  id => the hash that row must still produce
     * @return list<string>
     */
    private function macBreaks(LedgerRecordMacs $macs, array $tails, ?LedgerRootBoundary $boundary): array
    {
        if ($tails === []) {
            return [];
        }

        $breaks = [];
        $recorded = $macs->newestFor(array_keys($tails));

        foreach ($tails as $id => $expected) {
            $mac = $recorded[$id] ?? null;

            if (is_string($mac)) {
                if (! hash_equals($expected, $mac)) {
                    $breaks[] = "row #{$id}: content does not match the mac recorded for it — this row is the newest of its chain, so no successor's link covers it (replaced?)";
                }

                continue;
            }

            if ($boundary instanceof LedgerRootBoundary && $id > $boundary->id) {
                $breaks[] = "row #{$id}: newest row of its chain and no mac was recorded for it — written after macs began, so it was not written by this package (direct DB write?), or its mac was deleted";
            }
        }

        return $breaks;
    }

    /**
     * Breaks in the subject↔token binding: one subject must own exactly one token, and one token
     * must belong to exactly one subject.
     *
     * Deliberately raw and structural — no hashes, no key. Two aggregate queries, so it also covers
     * the two shapes the chain walk cannot see: a fabricated chain under a fresh token (the walk
     * verifies it happily; here the victim suddenly owns two tokens) and a row written with
     * `subject_token = NULL`, which the walk filters out entirely (`whereNotNull`) — counted here
     * only from the point chaining began, since pre-feature rows legitimately have none.
     *
     * Anonymized rows are exempt: erasure nulls `subject_id` on purpose and the token is what keeps
     * the proof linkable afterwards, so a null subject is not a binding violation.
     *
     * @return iterable<int, string>
     */
    private function tokenBindingBreaks(): iterable
    {
        // Counted in SQL over the distinct pairs, so only a subject or a token that breaks the
        // binding reaches PHP, and the memory this check needs does not grow with the ledger.
        //
        // `COUNT(DISTINCT a, b)` has no portable spelling — MySQL takes a column list, PostgreSQL
        // wants a row constructor, and SQLite takes neither — and both counts below need more than
        // one column to be right. Making the pairs distinct in a derived table and counting its
        // rows is the one shape that says the same thing on all three engines. Each count groups by
        // the separate columns, so two subjects cannot run together the way two values joined into
        // one string can.
        //
        // And the pairs are compared as bytes, because on MySQL they otherwise are not.
        //
        // DISTINCT and GROUP BY follow the column's collation. Laravel's default, utf8mb4_unicode_ci,
        // is case- and accent-insensitive and PAD SPACE; MySQL's own server default,
        // utf8mb4_0900_ai_ci, is NO PAD but just as case- and accent-insensitive. Under Laravel's
        // default on MySQL 8.4, two tokens differing only in case, and `subject_id` '5' against
        // '5 ', each collapse into one group, the case half under either collation, so the
        // fabricated second chain and the stolen token, the two shapes this whole method exists to
        // find, would be counted as one and never reported.
        //
        // CAST(… AS BINARY) restores byte grouping. It is the same repair, for the same reason,
        // that ProofColumnGuard::installMysql() already carries — that one is about `<=>` on a
        // trigger, this one about grouping in a verifier, and both are the collation reading two
        // different values as one.
        //
        // Only MySQL needs it. PostgreSQL's default collation is deterministic, so equality there
        // is byte-wise already, and SQLite compares BINARY unless a column declares otherwise.
        $binaryGrouping = DB::connection()->getDriverName() === 'mysql';

        // One subject, several tokens — the shape a fabricated chain creates. The tenant belongs in
        // the subject: SubjectToken mints per tenant, so the same person legitimately carries a
        // different token in each one.
        $subjects = DB::query()
            ->fromSub($this->distinctPairs(['subject_type', 'subject_id', 'tenant_id', 'subject_token'], $binaryGrouping), 'pairs')
            ->select(['subject_type', 'subject_id', 'tenant_id'])
            ->selectRaw('count(*) as tokens')
            ->groupBy(['subject_type', 'subject_id', 'tenant_id'])
            ->havingRaw('count(*) > 1')
            ->orderBy('subject_type')
            ->orderBy('subject_id')
            ->orderBy('tenant_id');

        // Only the subjects that carry more than one token, which an intact ledger has none of.
        foreach ($subjects->cursor() as $subject) {
            // `?` stands for a type the row does not carry. The id is never missing, since the pairs
            // are read only where it is set, and the count is an integer, or its digits under a
            // connection that returns every value as a string.
            yield sprintf(
                'subject %s#%s carries %d distinct subject_tokens — one subject has exactly one token, so a second chain was fabricated for them (the chain walk verifies each token separately and cannot see this)',
                is_string($subject->subject_type) ? $subject->subject_type : '?',
                is_scalar($subject->subject_id) ? (string) $subject->subject_id : '?',
                is_numeric($subject->tokens) ? (int) $subject->tokens : 0,
            );
        }

        // One token, several subjects — a token stolen onto another subject's rows. The type
        // belongs in the subject, so a token on App\Models\User#5 and on App\Models\Admin#5 counts
        // twice. The tenant does not: a subject whose token turns up in two tenants is still one
        // subject.
        $tokens = DB::query()
            ->fromSub($this->distinctPairs(['subject_type', 'subject_id', 'subject_token'], $binaryGrouping), 'pairs')
            ->select('subject_token')
            ->selectRaw('count(*) as subjects')
            ->groupBy('subject_token')
            ->havingRaw('count(*) > 1')
            ->orderBy('subject_token');

        // Only the tokens shared by more than one subject, which an intact ledger has none of.
        foreach ($tokens->cursor() as $shared) {
            $token = is_string($shared->subject_token) ? $shared->subject_token : '?';

            yield sprintf(
                'subject_token %s is shared by %d subjects — a token belongs to exactly one subject',
                substr($token, 0, 12).'…',
                is_numeric($shared->subjects) ? (int) $shared->subjects : 0,
            );
        }

        // A row with no token, written after chaining began. The walk filters those out, so without
        // this they are invisible — while the gate, which reads by subject id, still counts them.
        $firstChainedId = DB::table('legal_consents')->whereNotNull('prev_record_hash')->min('id');

        if ($firstChainedId !== null) {
            $tokenless = DB::table('legal_consents')
                ->whereNull('subject_token')
                ->where('id', '>', $firstChainedId)
                ->count();

            if ($tokenless > 0) {
                yield "{$tokenless} row(s) written after chaining began carry no subject_token — the chain walk skips them entirely, while the gate still counts them (direct DB write?)";
            }
        }
    }

    /**
     * The distinct values of these columns among the rows that carry a subject and a token, compared
     * as bytes where the engine would otherwise compare them by collation.
     *
     * @param  non-empty-list<'subject_type'|'subject_id'|'tenant_id'|'subject_token'>  $columns
     */
    private function distinctPairs(array $columns, bool $asBytes): QueryBuilder
    {
        $selected = [];
        $subjectType = null;

        // Each expression names one of the four columns the type above allows and nothing else, so
        // static analysis reads the statement's text as it is written here.
        foreach ($columns as $column) {
            if ($column === 'subject_type') {
                $subjectType = $this->currentSubjectType($asBytes);

                continue;
            }

            $selected[] = $asBytes ? DB::raw("CAST(`{$column}` AS BINARY) as `{$column}`") : $column;
        }

        $pairs = DB::table('legal_consents')->select($selected);

        // The type comes last, with the bindings its case takes. The readers take the pairs by
        // column name, so the order of the columns says nothing.
        if ($subjectType !== null) {
            $pairs->selectRaw($subjectType[0], $subjectType[1]);
        }

        return $pairs->distinct()
            ->whereNotNull('subject_id')
            ->whereNotNull('subject_token');
    }

    /**
     * `subject_type` as one subject's current spelling ({@see SubjectTypes}): rows written before a
     * morph map stand under the class name, and the rows after it continue the same chain under the
     * alias, so both are one subject with one token rather than two subjects sharing it. The class
     * names and the aliases travel as bindings beside the text.
     *
     * @return array{0: literal-string, 1: list<string>}
     */
    private function currentSubjectType(bool $asBytes): array
    {
        [$current, $bindings] = SubjectTypes::currentIn('subject_type');

        return [$asBytes ? 'CAST('.$current.' AS BINARY) as `subject_type`' : $current.' as subject_type', $bindings];
    }
}
