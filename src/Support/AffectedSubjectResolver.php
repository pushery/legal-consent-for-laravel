<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Support;

use Closure;
use Generator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Pushery\LegalConsent\Enums\ConsentAction;
use Pushery\LegalConsent\Models\LegalDocument;
use stdClass;

/**
 * Yields the subjects a version is owed to — and which subjects those are depends on the notice
 * mode, because "must re-consent" and "must be told" are two different populations.
 *
 * A gating version (active re-consent) is owed to the parties of its language that have not agreed to
 * the new major: those who accepted the document in that language and whose last acceptance, in whatever
 * language, is of an earlier major. The gate goes by the last acceptance as well, so nobody it lets
 * through is written to. Whoever accepted the document in another language alone is owed the version of
 * that language.
 *
 * A non-gating version (info-only, deemed consent) is owed to every current party of its language.
 * § 327r Abs. 2, § 675g Abs. 1, P2B Art. 3(2) and DSA Art. 14(2) attach the duty to being a party,
 * not to holding an outdated version — and P2B Art. 3(3) makes a change implemented without it
 * void, so under-reaching here is the expensive direction.
 *
 * Either way a party is somebody who has accepted the document and not ended it since. Whether a
 * contract runs on for a while after it was terminated only the application knows, so a notice owed
 * for that time is the application's to send.
 *
 * Restricting both to the major-version predicate would make the non-gating modes unreachable:
 * the publisher refuses a non-gating mode on a major bump of a contract, so such a change is
 * necessarily a minor bump, and everybody it is owed to has accepted that major already. The sweep
 * would then report success over an empty set and stamp its watermark.
 *
 * Streamed lazily in bounded chunks and hydrated per subject_type in one query each (no N+1), so
 * peak memory is bounded by the chunk size rather than by the size of the population — a large
 * user base never loads at once.
 *
 * Not final, so a subclass can override the two protected seams, {@see keysetSeekDriver} and
 * {@see chunkSize}.
 */
readonly class AffectedSubjectResolver
{
    private const int CHUNK = 500;

    public function __construct(private TenantContext $tenant) {}

    /**
     * The driver whose keyset-seek shape {@see forVersion} uses. A protected seam, so the OR-form
     * branch can be selected on any engine; by default it resolves the live connection driver.
     */
    protected function keysetSeekDriver(): string
    {
        return DB::connection()->getDriverName();
    }

    /**
     * Whether {@see forVersion}'s keyset seek uses the sargable row-value tuple. Only PostgreSQL and
     * SQLite range-scan the composite index for it. Every other engine keeps the portable OR/tie-break
     * form: MySQL will not range-scan the tuple, MariaDB reports its own driver name (`mariadb`, never
     * `mysql`, since Laravel 11), SQL Server does not compile the tuple to valid syntax, and an unknown
     * driver is unproven — so the row-value seek is opt-in per proven engine, not the default.
     */
    protected function usesRowValueSeek(string $driver): bool
    {
        return $driver === 'pgsql' || $driver === 'sqlite';
    }

    /**
     * How many subjects {@see forVersion} loads per page. A protected seam like
     * {@see keysetSeekDriver}, so a page boundary can be crossed with a handful of subjects.
     *
     * Read once per call and reused for the limit, the loop condition and the hydration batch. A
     * value that changed between them would page past subjects it never yielded.
     */
    protected function chunkSize(): int
    {
        return self::CHUNK;
    }

    /**
     * @param  int|null  $maxConsentId  Only consider ledger rows up to this id — a snapshot of the
     *                                  ledger taken before the caller starts writing. It fixes the
     *                                  population to the parties as they stood at that moment: a
     *                                  subject whose first accepting row lands while the stream is
     *                                  still paging is not part of it, so a long run does not
     *                                  chase a growing population. Rows the caller appends for
     *                                  subjects it was already handed change nothing about the
     *                                  pages still to come, because the keyset cursor is past
     *                                  them. A re-run takes a fresh snapshot.
     * @param  bool  $skipNotified  Only the subjects a notice sweep still has to serve: none with a
     *                              delivery proof for this version, none whose notice is on its way
     *                              or has failed too often, and of a version a sweep has stamped
     *                              already only those whose notice failed or was lost on its way.
     *                              The proof of a notice that lacked its mandatory content counts
     *                              until the wording is corrected.
     * @return LazyCollection<int, Model>
     */
    public function forVersion(LegalDocument $version, ?int $maxConsentId = null, bool $skipNotified = false): LazyCollection
    {
        $accepting = array_map(static fn (ConsentAction $action): string => $action->value, ConsentAction::accepting());
        $size = $this->chunkSize();
        $narrow = $skipNotified ? $this->withoutAlreadyNotified($version) : null;

        $page = fn (): QueryBuilder => DB::table('legal_consents')
            ->select('subject_type', 'subject_id')
            ->where('document_key', $version->key)
            ->where('locale', $version->locale)
            // The notice sweep crosses tenants, so scope subjects to this version's tenant.
            //
            // `?? ''` and the `->when()` around it are deliberate (see below). The column is NOT
            // NULL DEFAULT '', but a model that was just created has no value loaded for it:
            // `$version->tenant_id` is null on a fresh insert and only becomes '' after a refresh.
            // `where('tenant_id', null)` compiles to IS NULL, which matches no row of a NOT NULL
            // column, so the sweep would resolve zero subjects and notify nobody, silently.
            //
            // The filter stays conditional. Unconditional, it would let `tenant_id` lead the
            // affected-subject index, since a NOT NULL DEFAULT '' column makes the predicate hold
            // in both modes, but with tenancy off a version that belongs to a tenant must still
            // reach subjects whose consents sit in the shared bucket: the stamping hook is inert
            // while tenancy is off, and the proof row would otherwise be invisible to the tenant
            // it belongs to. That is also why tenant_id does not lead the index: a leading column
            // that is sometimes absent from the predicate cannot be one. It trails it instead.
            ->when($this->tenant->enabled(), fn (QueryBuilder $query): QueryBuilder => $query->where('tenant_id', $version->tenant_id ?? ''))
            ->when($maxConsentId !== null, fn (QueryBuilder $query): QueryBuilder => $query->where('id', '<=', $maxConsentId))
            ->tap(static fn (QueryBuilder $query): QueryBuilder => $narrow instanceof Closure ? $narrow($query) : $query)
            ->whereNotNull('subject_type')
            ->whereNotNull('subject_id')
            ->whereIn('action', $accepting)
            ->tap(fn (QueryBuilder $query): QueryBuilder => $this->withoutALater(ConsentAction::ending(), $query, 'legal_consents', $version, $maxConsentId))
            ->tap(fn (QueryBuilder $query): QueryBuilder => $this->withoutATwinUnderTheAlias($query, $version, [$version->locale], $accepting, $maxConsentId))
            // The one mode-dependent condition. Everything else about this query — the keyset
            // paging, the tenant scoping, the resume predicate, the ledger snapshot — is identical
            // for both populations.
            ->when(
                $version->noticeMode()->gates(),
                fn (QueryBuilder $query): QueryBuilder => $this->withoutTheMajorAccepted($query, $version, $accepting, $maxConsentId)
            )
            ->groupBy('subject_type', 'subject_id')
            ->orderBy('subject_type')
            ->orderBy('subject_id')
            ->limit($size);

        // Keyset paging on (subject_type, subject_id), not lazy()/chunk(): those page with
        // LIMIT/OFFSET, and OFFSET on a grouped query re-runs the whole aggregation every page and
        // discards the first OFFSET groups — quadratic. The group key is the sort key, so a
        // strict `> (lastType, lastId)` resumes where the last page ended — but how that seek is
        // written decides whether the whole sweep is linear (see the engine branch below). Both
        // forms lean on `legal_consents_affected_subject_idx` (document_key, locale, subject_type,
        // subject_id, tenant_id; migrations 000013 and 000026). Filtering those columns
        // pre-aggregation is equivalent to filtering groups — each group is one (subject_type,
        // subject_id) pair.
        //
        // With tenancy on, the linearity holds per (document_key, locale), not per tenant. The
        // tenant filter is evaluated inside the index, so a row of another tenant costs an index
        // entry rather than a table read. But `tenant_id` trails the index, so the seek still walks
        // the entries of every tenant within (document_key, locale): the sweep is linear in that
        // pair's entries, not in the calling tenant's own share of them.
        //
        // `tenant_id` cannot lead the index. See the note at the filter itself: with tenancy off, a
        // version that belongs to a tenant must still reach subjects whose consents sit in the
        // shared bucket, so the predicate cannot be unconditional, and a column that is sometimes
        // absent from the predicate cannot lead an index.
        $driver = $this->keysetSeekDriver();

        return LazyCollection::make(function () use ($page, $driver, $size): Generator {
            $lastType = null;
            $lastId = null;

            do {
                $query = $page();

                if ($lastType !== null) {
                    // PostgreSQL + SQLite range-scan the composite index for the sargable row-value
                    // tuple form, so the whole sweep is linear (measured ~20x faster than the OR form
                    // at 160k rows). Every other engine keeps the portable OR/tie-break form (see
                    // {@see usesRowValueSeek}): MySQL will not range-scan the index for a row-value
                    // comparison, MariaDB reports its own driver name, and an unknown driver may not
                    // compile whereRowValues at all — the index still cuts the constant enormously
                    // there, though that path stays super-linear. An engine-appropriate seek.
                    // Both seek forms resume at the same place and return the same rows; what this
                    // branch decides is whether the sweep stays linear on this engine.
                    if ($this->usesRowValueSeek($driver)) {
                        $query->whereRowValues(['subject_type', 'subject_id'], '>', [$lastType, $lastId]);
                    } else {
                        $query->where(function (QueryBuilder $seek) use ($lastType, $lastId): void {
                            $seek->where('subject_type', '>', $lastType)
                                ->orWhere(fn (QueryBuilder $tie): QueryBuilder => $tie->where('subject_type', $lastType)->where('subject_id', '>', $lastId));
                        });
                    }
                }

                $rows = $query->get();

                foreach ($rows as $row) {
                    yield $row;
                }

                $last = $rows->last();
                $lastType = $last instanceof stdClass ? $last->subject_type : null;
                $lastId = $last instanceof stdClass ? $last->subject_id : null;
            } while ($rows->count() === $size);
        })
            ->chunk($size)
            ->flatMap(fn (LazyCollection $chunk): Collection => $this->hydrate($chunk));
    }

    /**
     * How many subjects a version reaches, without hydrating any of them. `affects()` only needs the
     * number for an advisory line, so counting the grouped set with one aggregate query
     * (`COUNT(*) FROM (… GROUP BY subject …)`) is the right shape — the streaming hydrate path of
     * {@see forVersion} loads real subject models 500 at a time, which is wasteful (and slow, and
     * memory-heavy) purely to arrive at a count in a Livewire web request.
     *
     * This counts distinct (subject_type, subject_id) acceptance-groups in the ledger. It differs
     * from `forVersion(...)->count()` only for an orphaned group whose `subject_type` no longer maps
     * to a live model class — the hydrate path silently drops those (it cannot build the model),
     * this counts them. For any app whose subjects still exist the two are identical; and counting
     * every ledger population the version reaches is the more faithful answer for an advisory number.
     *
     * `$skipNotified` applies {@see forVersion}'s resume predicate to the same grouped set, so a
     * caller that wants "how many does a resumed run still owe" no longer has to stream and hydrate
     * the remaining population to arrive at a number. It is the same predicate, from the same
     * method, so the two answers cannot drift.
     *
     * Swapping `forVersion(...)->count()` for this changes the reported number for an orphaned
     * group, in the direction the paragraph above describes: such a group is counted here and
     * dropped there. That is the honest answer for an audience size — the acceptance is on file and
     * the notice is owed to it — but it is not the number of notifications a run will manage to
     * send, so a line that promises deliveries has to say which of the two it is reporting.
     */
    public function countForVersion(LegalDocument $version, ?int $maxConsentId = null, bool $skipNotified = false): int
    {
        return $this->countGrouped(
            $version,
            [$version->locale],
            $maxConsentId,
            $skipNotified ? $this->withoutAlreadyNotified($version) : null,
        );
    }

    /**
     * How many subjects of the version's audience the sweep has given up on: their notice failed
     * `notifications.max_attempts` times and no proof says that one reached them ({@see NoticeAttempts}).
     *
     * Counted over the audience and not over the attempts alone, because the attempts outlive the
     * reason for the notice. A subject whose mailbox refused every one of them signs in, meets the
     * gate and agrees, and from then on the version owes it nothing.
     */
    public function countUnreachable(LegalDocument $version): int
    {
        if (! NoticeAttempts::tracked()) {
            return 0;
        }

        $unproved = $this->withoutProof($version);

        return $this->countGrouped(
            $version,
            [$version->locale],
            null,
            static fn (QueryBuilder $query): QueryBuilder => NoticeAttempts::whereGivenUp($unproved($query), $version),
        );
    }

    /**
     * How many subjects a release reaches — one document across several locales, counted once each.
     *
     * {@see countForVersion} answers per (key, locale), because that is the unit a notice sweep
     * works on: a consent row carries the locale it was given in. A release is the other unit. It
     * writes one version across every locale it covers, in one transaction, and the number an
     * operator reads under it is about people — so a subject who accepted the German text and a
     * subject who accepted the French one are two, and somebody who accepted both is one.
     *
     * Summing `countForVersion()` over the released rows answers neither: it double-counts the
     * bilingual subject. Reporting the first row's count answers the language that happened to come
     * back first, which can be 0 where the honest answer is 1, under a sentence saying the release
     * reaches nobody.
     *
     * So the grouping drops `locale` and the locale filter becomes a set. The gating predicate is the
     * one {@see countForVersion} reads as well: somebody whose last acceptance is of the new major is
     * not behind on it, in whatever language they gave it. That is the same claim the gate itself makes
     * — the major is a property of the document, not of its translations.
     *
     * @param  list<string>  $locales  the locales this release covered
     */
    public function countForRelease(LegalDocument $version, array $locales, ?int $maxConsentId = null): int
    {
        return $this->countGrouped($version, $locales, $maxConsentId, null);
    }

    /**
     * The one grouped query every count reads, so their answers cannot drift apart.
     *
     * @param  list<string>  $locales
     * @param  (Closure(QueryBuilder): QueryBuilder)|null  $narrow  keeps only some of the audience
     */
    private function countGrouped(LegalDocument $version, array $locales, ?int $maxConsentId, ?Closure $narrow): int
    {
        $accepting = array_map(static fn (ConsentAction $action): string => $action->value, ConsentAction::accepting());

        $grouped = DB::table('legal_consents')
            ->select('subject_type', 'subject_id')
            ->where('document_key', $version->key)
            ->whereIn('locale', $locales)
            // Guarded and null-coerced for the same reasons as the sibling above.
            ->when($this->tenant->enabled(), fn (QueryBuilder $query): QueryBuilder => $query->where('tenant_id', $version->tenant_id ?? ''))
            ->when($maxConsentId !== null, fn (QueryBuilder $query): QueryBuilder => $query->where('id', '<=', $maxConsentId))
            ->tap(static fn (QueryBuilder $query): QueryBuilder => $narrow instanceof Closure ? $narrow($query) : $query)
            ->whereNotNull('subject_type')
            ->whereNotNull('subject_id')
            ->whereIn('action', $accepting)
            ->tap(fn (QueryBuilder $query): QueryBuilder => $this->withoutALater(ConsentAction::ending(), $query, 'legal_consents', $version, $maxConsentId))
            ->tap(fn (QueryBuilder $query): QueryBuilder => $this->withoutATwinUnderTheAlias($query, $version, $locales, $accepting, $maxConsentId))
            ->when(
                $version->noticeMode()->gates(),
                fn (QueryBuilder $query): QueryBuilder => $this->withoutTheMajorAccepted($query, $version, $accepting, $maxConsentId)
            )
            ->groupBy('subject_type', 'subject_id');

        return DB::query()->fromSub($grouped, 'affected')->count();
    }

    /**
     * Keeps an accepting row only while none of the given actions follows it in what its subject did
     * with the document, in the order {@see ConsentGate} folds a history in: `accepted_at`, then `id`.
     * Like the gate it reads every language, because an ending holds in all of them.
     *
     * With the ending actions it keeps the acceptances of a party. A subject that terminated, withdrew
     * or declined is none until it accepts again, and an objection or a request to opt in changes
     * nothing about that.
     *
     * Read with the same tenant and the same snapshot of the ledger as the query around it, and under
     * either spelling of the subject's type ({@see SubjectTypes}).
     *
     * @param  list<ConsentAction>  $actions
     * @param  string  $row  the name the query reads the accepting row under
     */
    private function withoutALater(array $actions, QueryBuilder $query, string $row, LegalDocument $version, ?int $maxConsentId): QueryBuilder
    {
        $values = array_map(static fn (ConsentAction $action): string => $action->value, $actions);

        foreach (SubjectTypes::comparisons('later.subject_type', $row.'.subject_type') as $ofTheSubject) {
            $query->whereNotExists(fn (QueryBuilder $later): QueryBuilder => $ofTheSubject($later->from('legal_consents as later'))
                ->whereColumn('later.subject_id', $row.'.subject_id')
                ->where('later.document_key', $version->key)
                ->whereIn('later.action', $values)
                ->where(static fn (QueryBuilder $after): QueryBuilder => $after
                    ->whereColumn('later.accepted_at', '>', $row.'.accepted_at')
                    ->orWhere(static fn (QueryBuilder $tie): QueryBuilder => $tie
                        ->whereColumn('later.accepted_at', '=', $row.'.accepted_at')
                        ->whereColumn('later.id', '>', $row.'.id')))
                ->when($this->tenant->enabled(), static fn (QueryBuilder $scoped): QueryBuilder => $scoped->whereColumn('later.tenant_id', $row.'.tenant_id'))
                ->when($maxConsentId !== null, static fn (QueryBuilder $snapshot): QueryBuilder => $snapshot->where('later.id', '<=', $maxConsentId)));
        }

        return $query;
    }

    /**
     * Leaves out the rows a subject wrote under its class name before the application registered a
     * morph map, where the same subject has accepting rows under the alias as well. Those decide for
     * the subject, so it is served once, under the spelling it has now ({@see SubjectTypes}), and
     * never twice in one sweep. Without a map nothing is left out.
     *
     * A row under the alias that the subject has ended since decides nothing, or a subject that ended
     * the document under the alias and accepted it again under its class name would be served nowhere.
     *
     * The alias has to differ from the type of the row itself. A map may give a class its own name,
     * and MySQL compares the two without regard to case, so such a row would be left out for its
     * own sake.
     *
     * Applied to the streaming query and to the counting one alike, with the locales each reads.
     *
     * @param  list<string>  $locales
     * @param  list<string>  $accepting
     */
    private function withoutATwinUnderTheAlias(QueryBuilder $query, LegalDocument $version, array $locales, array $accepting, ?int $maxConsentId): QueryBuilder
    {
        foreach (SubjectTypes::aliasComparisons('twin.subject_type', 'legal_consents.subject_type') as $underTheAlias) {
            $query->whereNotExists(fn (QueryBuilder $twin): QueryBuilder => $underTheAlias($twin->from('legal_consents as twin'))
                ->whereColumn('twin.subject_type', '!=', 'legal_consents.subject_type')
                ->whereColumn('twin.subject_id', 'legal_consents.subject_id')
                ->where('twin.document_key', $version->key)
                ->whereIn('twin.locale', $locales)
                ->whereIn('twin.action', $accepting)
                ->when($this->tenant->enabled(), fn (QueryBuilder $scoped): QueryBuilder => $scoped->whereColumn('twin.tenant_id', 'legal_consents.tenant_id'))
                ->when($maxConsentId !== null, fn (QueryBuilder $snapshot): QueryBuilder => $snapshot->where('twin.id', '<=', $maxConsentId))
                ->tap(fn (QueryBuilder $standing): QueryBuilder => $this->withoutALater(ConsentAction::ending(), $standing, 'twin', $version, $maxConsentId)));
        }

        return $query;
    }

    /**
     * Narrows the audience of a gating version to the subjects whose last acceptance is of an earlier
     * major. A consent attaches to the document and not to the language it was read in, so the gate
     * takes the last one given in any of them ({@see ConsentGate}), and a subject the gate lets
     * through is not asked to agree again. Read in the version's own language alone, a subject who
     * agreed in another one would stay in the audience for a notice that is held back before it goes
     * out, because the notice asks the gate's question once more.
     *
     * An acceptance of the major that the subject ended or that a later acceptance replaced holds
     * nothing, for the gate as well, so it keeps nobody out of the audience.
     *
     * Applied to the streaming query and to the counting one alike, with the same tenant and the same
     * snapshot of the ledger, and under either spelling of the subject's type ({@see SubjectTypes}).
     *
     * @param  list<string>  $accepting
     */
    private function withoutTheMajorAccepted(QueryBuilder $query, LegalDocument $version, array $accepting, ?int $maxConsentId): QueryBuilder
    {
        foreach (SubjectTypes::comparisons('held.subject_type', 'legal_consents.subject_type') as $ofTheSubject) {
            $query->whereNotExists(fn (QueryBuilder $held): QueryBuilder => $ofTheSubject($held->from('legal_consents as held'))
                ->whereColumn('held.subject_id', 'legal_consents.subject_id')
                ->where('held.document_key', $version->key)
                ->where('held.document_major_version', '>=', $version->major_version)
                ->whereIn('held.action', $accepting)
                ->when($this->tenant->enabled(), fn (QueryBuilder $scoped): QueryBuilder => $scoped->whereColumn('held.tenant_id', 'legal_consents.tenant_id'))
                ->when($maxConsentId !== null, fn (QueryBuilder $snapshot): QueryBuilder => $snapshot->where('held.id', '<=', $maxConsentId))
                ->tap(fn (QueryBuilder $latest): QueryBuilder => $this->withoutALater([...ConsentAction::accepting(), ...ConsentAction::ending()], $latest, 'held', $version, $maxConsentId)));
        }

        return $query;
    }

    /**
     * Resumability (notice sweep): skip subjects who already have a durable-medium proof row for
     * this version, and those whose notice is still on its way or has failed
     * `notifications.max_attempts` times ({@see NoticeAttempts}). A run killed or overtaken
     * mid-sweep (the 55-minute lock can expire on a large population) resumes on the subjects still
     * owed a notice instead of re-sending from the top — and, crucially, it stops the
     * concurrent/re-run case from writing a second proof row for a subject already notified. A
     * version that carries its watermark came back for the notices that failed or were lost, and
     * only their subjects are served.
     * Delivery stays at-least-once (a proof written by a genuinely simultaneous sweep in the same
     * window is still tolerated — see the command docblock); this removes the bulk of the
     * duplication, not a unique constraint.
     *
     * One method, applied to both the streaming query and the counting one, because the whole point
     * of counting is to predict what the stream will serve. Two copies of this predicate would be
     * two answers to that question, and the one nobody runs is the one that rots.
     *
     * @return Closure(QueryBuilder): QueryBuilder
     */
    private function withoutAlreadyNotified(LegalDocument $version): Closure
    {
        $unproved = $this->withoutProof($version);

        // A proof row is written on delivery, so a subject whose notice is still in the queue has
        // none yet, and neither has one the mail transport refuses every time. Without the attempts
        // a run started over a backlog queued the backlog again, and a refused address was sent a
        // fresh notice on every run.
        return static fn (QueryBuilder $query): QueryBuilder => NoticeAttempts::whereStillOwed($unproved($query), $version);
    }

    /**
     * Leaves out the subjects with a delivery proof for the version.
     *
     * The proof of a notice that lacked its mandatory content counts for as long as the notice still
     * lacks it, or every run would send the same text again. Once the wording is corrected it no longer
     * does: that subject is owed the complete notice, and a version cleared with
     * `legal-consent:renotify` reaches it.
     *
     * Under either spelling of the subject's type ({@see SubjectTypes}): a proof written after a morph
     * map stands under the alias, the consent it proves notice of may stand under the class name.
     *
     * @return Closure(QueryBuilder): QueryBuilder
     */
    private function withoutProof(LegalDocument $version): Closure
    {
        // Asked once for the whole audience: the answer depends on the version and its language, not
        // on who receives the notice.
        $complete = NoticeMailConfig::notificationFor($version->noticeMode(), $version)->completeInItsLanguage();

        return static function (QueryBuilder $query) use ($version, $complete): QueryBuilder {
            foreach (SubjectTypes::comparisons('legal_notices.subject_type', 'legal_consents.subject_type') as $ofTheSubject) {
                $query->whereNotExists(static fn (QueryBuilder $proof): QueryBuilder => $ofTheSubject($proof->from('legal_notices'))
                    ->whereColumn('legal_notices.subject_id', 'legal_consents.subject_id')
                    ->where('legal_notices.document_id', $version->getKey())
                    ->when($complete, static fn (QueryBuilder $counting): QueryBuilder => $counting->where('legal_notices.mandatory_content_ok', true)));
            }

            return $query;
        };
    }

    /**
     * @param  LazyCollection<int, stdClass>  $chunk
     * @return Collection<int, Model>
     */
    private function hydrate(LazyCollection $chunk): Collection
    {
        $models = new Collection;

        foreach ($chunk->groupBy('subject_type') as $type => $rows) {
            // groupBy() keys each group by its subject_type, and PHP turns a numeric one into an INT
            // key: the alias of `Relation::morphMap(['404' => User::class])` arrives as 404. The
            // ledger and the morph map both hold the string, so it is cast back before the lookup.
            // Without the cast every subject under a numeric alias was skipped as unmapped, and the
            // notice sweep stamped its version as notified having sent nothing.
            $class = $this->modelClass((string) $type);

            if ($class === null) {
                continue; // unmapped / non-model subject_type — skip
            }

            $ids = $rows->pluck('subject_id')->all();

            foreach ($class::query()->whereKey($ids)->get() as $model) {
                $models->push($model);
            }
        }

        return $models;
    }

    /**
     * Reverse a stored subject_type back to a model class, honoring a configured morph
     * map (Relation::enforceMorphMap) — where subject_type is the alias, not the FQCN.
     *
     * @return class-string<Model>|null
     */
    private function modelClass(string $type): ?string
    {
        $class = Relation::getMorphedModel($type) ?? $type;

        return is_a($class, Model::class, true) ? $class : null;
    }
}
