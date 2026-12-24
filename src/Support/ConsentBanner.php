<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as SupportCollection;
use Pushery\LegalConsent\Enums\ConsentAction;
use Pushery\LegalConsent\Enums\NoticeMode;
use Pushery\LegalConsent\Models\LegalDocument;

/**
 * Data for the non-blocking countdown banner shown during the grace period — after a
 * material change has been announced (announce_from) but before it is enforced
 * (enforce_from). This satisfies § 308 Nr. 5 BGB (reasonable period + notice of the
 * consequence) and lets the subject cancel/delete before the change takes effect.
 *
 * It returns only data — the optional Blade stub renders it (no framework UI here).
 */
final readonly class ConsentBanner
{
    public function __construct(
        private ConsentGate $gate,
        private string $defaultLocale = 'de',
    ) {}

    /**
     * Pending material changes the subject has not yet accepted, currently within their
     * grace window.
     *
     * `headline` is the first line of the version's published change description, `agree_by` the date to
     * agree by as the re-consent notice writes it, in the language of the banner.
     *
     * @param  array<string, int>|null  $accepted  the subject's current holdings — a presence map, see
     *                                             ConsentGate::currentHoldings() — for at least the keys
     *                                             this banner asks about; read here, for those keys only,
     *                                             when null
     * @return list<array{key: string, version: string, title: string, headline: ?string, announce_from: ?string, enforce_from: ?string, agree_by: ?string, days_left: int}>
     */
    public function pendingFor(Model $subject, ?string $locale = null, ?CarbonImmutable $now = null, ?array $accepted = null): array
    {
        $now ??= CarbonImmutable::now();
        $locale ??= $this->defaultLocale;
        $upcoming = $this->upcomingReconsentFor($subject, $locale, $now);

        if ($upcoming->isEmpty()) {
            return [];
        }

        // Only the keys this banner asks about, as the gate reads them: the ledger grows for the life
        // of the account, and the rows of every other document would be folded only to be dropped.
        $accepted ??= $this->gate->currentHoldings($subject, $this->keysOf($upcoming));
        $headlines = $this->headlinesOf($upcoming);
        $pending = [];

        foreach ($upcoming as $document) {
            // A presence check — see ConsentGate::currentHoldings(). At major 0 the old
            // `($accepted[$key] ?? 0) >= $major` was true for everyone, so this banner stayed
            // silent for a document nobody had accepted.
            if (ConsentGate::holds($accepted, $document->key, $document->major_version)) {
                continue; // subject already accepted this version
            }

            $enforce = $document->enforce_from;

            // The `?->` in this payload cannot fire, and the filter above is the reason: it
            // requires `announced()` (which demands a real `announce_from`) and
            // `enforce_from instanceof CarbonImmutable`, so both fields are non-null by the time
            // they get here. The same holds in informationalFor(), whose filter makes the same two
            // demands.
            //
            // deemedFor() is the exception and its `?->` is load-bearing: that filter asks about
            // the objection deadline -- the right question there, since silence binds at the
            // deadline rather than at the effective date -- and never looks at `enforce_from`, so
            // a row carrying a deadline and no effective date reaches its payload.
            $pending[] = [
                'key' => $document->key,
                'version' => $document->version,
                'title' => $document->title,
                'headline' => $this->headlineOf($headlines, $document),
                'announce_from' => $document->announce_from?->toIso8601String(),
                'enforce_from' => $enforce?->toIso8601String(),
                'agree_by' => $enforce instanceof CarbonImmutable ? CalendarDate::readable($enforce, $locale) : null,
                'days_left' => $enforce instanceof CarbonImmutable ? max(0, (int) $now->diffInDays($enforce)) : 0,
            ];
        }

        return $pending;
    }

    /**
     * Info-only changes (NoticeMode::InfoPush) currently in their notice window — a
     * dismissible "this was updated, no action required" banner, distinct from the
     * countdown grace banner. Info-only applies to everyone equally, so it is not
     * per-subject: it takes effect regardless of the subject's reaction.
     *
     * @return list<array{key: string, version: string, title: string, headline: ?string, effective_from: ?string, offers_termination: bool}>
     */
    public function informationalFor(?string $locale = null, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $locale ??= $this->defaultLocale;

        // An info-only change keeps its notice up until its date, also once a later version of the
        // document has been published.
        $changes = $this->cache()->announcedChangesFor($locale)
            ->filter(
                // The stored column, not noticeMode(): a null notice_mode is not an info push (the
                // accessor would derive one from requires_reconsent), matching the previous SQL filter.
                //
                // The type is checked too, for the same reason the gate checks it: an informational
                // page can only be published silently, but this must not depend on the publisher
                // having been the only way into the row. A hand-edited or restored row marked
                // info_push would otherwise put "please take notice" on the banner for an Impressum,
                // which asks the reader for nothing.
                fn (LegalDocument $document): bool => $document->type->isConsentBearing()
                    && $document->notice_mode === NoticeMode::InfoPush
                    && $this->announced($document, $now)
                    && $document->enforce_from instanceof CarbonImmutable
                    && $document->enforce_from->greaterThan($now)
            );

        $informational = [];
        $headlines = $this->headlinesOf($changes);

        foreach ($changes as $document) {
            $informational[] = [
                'key' => $document->key,
                'version' => $document->version,
                'title' => $document->title,
                'headline' => $this->headlineOf($headlines, $document),
                'effective_from' => $document->enforce_from?->toIso8601String(),
                'offers_termination' => (bool) $document->offers_termination,
            ];
        }

        return $informational;
    }

    /**
     * Deemed-consent (Zustimmungsfiktion) changes still within their objection window, for a
     * subject who is a party to the contract, holds an older version of it and whose last word on
     * it does not answer the change ({@see hasAnswered()}) — the banner that surfaces the
     * objection / free-termination options while the subject can still exercise them (§ 308 Nr. 5
     * lit. a BGB). The fiction binds the parties and nobody else, so nobody else is offered an
     * objection. `days_left` counts down to the objection deadline, not the effective date.
     *
     * `object_by` is the objection deadline as the notice writes it, in the language of the banner;
     * `objection_date` keeps the ISO date for a program that reads the payload.
     *
     * @param  array<string, int>|null  $accepted  the subject's current holdings — a presence map, see
     *                                             ConsentGate::currentHoldings() — for at least the keys
     *                                             this banner asks about; read here, for those keys only,
     *                                             when null. A key present in it is a contract the
     *                                             subject is a party to
     * @return list<array{key: string, version: string, title: string, headline: ?string, objection_deadline: ?string, objection_date: ?string, object_by: ?string, enforce_from: ?string, days_left: int}>
     */
    public function deemedFor(Model $subject, ?string $locale = null, ?CarbonImmutable $now = null, ?array $accepted = null): array
    {
        $now ??= CarbonImmutable::now();
        $deemed = [];
        $documents = $this->deemedDocumentsFor($subject, $locale, $now, $accepted);
        $headlines = $this->headlinesOf($documents);

        foreach ($documents as $document) {
            $deadline = $document->objection_deadline;

            $deemed[] = [
                'key' => $document->key,
                'version' => $document->version,
                'title' => $document->title,
                'headline' => $this->headlineOf($headlines, $document),
                'objection_deadline' => $deadline?->toIso8601String(),
                // The calendar date the § 308 Nr. 5 lit. b warning names, twice: as an ISO date for a
                // program that reads the payload, and in `object_by` as the notice writes it, so the
                // banner repeats the notice's sentence rather than a second rendering of the same instant.
                'objection_date' => $deadline?->toDateString(),
                'object_by' => $deadline instanceof CarbonImmutable ? CalendarDate::readable($deadline, $locale ?? $this->defaultLocale) : null,
                'enforce_from' => $document->enforce_from?->toIso8601String(),
                'days_left' => $deadline instanceof CarbonImmutable ? max(0, (int) $now->diffInDays($deadline)) : 0,
            ];
        }

        return $deemed;
    }

    /**
     * The documents behind {@see deemedFor()}: the same set, as the versions themselves.
     *
     * The re-consent form lists these to take the objection or the free termination the notice and
     * this banner point at, and it needs what the banner's rows leave out: the version, to decide
     * whether the notice owed the termination line ({@see FreeTermination}), and the document, to
     * link its text.
     *
     * @param  array<string, int>|null  $accepted  see {@see deemedFor()}
     * @return list<LegalDocument>
     */
    public function deemedDocumentsFor(Model $subject, ?string $locale = null, ?CarbonImmutable $now = null, ?array $accepted = null): array
    {
        $now ??= CarbonImmutable::now();
        $upcoming = $this->upcomingDeemed($locale ?? $this->defaultLocale, $now);

        if ($upcoming->isEmpty()) {
            return [];
        }

        $keys = $this->keysOf($upcoming);
        $accepted ??= $this->gate->currentHoldings($subject, $keys);
        $deemed = [];

        // Resolved for the whole set at once, and only once the first document actually needs it.
        // This runs on every authenticated page render, and asking per document put one ledger
        // query inside the loop — 1 + N per render, where N is the number of objection windows open
        // at the same time. Those windows stay open for weeks and several contracts run in
        // parallel, so N is routinely more than one. Still lazy: a subject who is a party to none
        // of the changes pays nothing beyond the holdings.
        $standing = null;

        foreach ($upcoming as $document) {
            if (! isset($accepted[$document->key])) {
                continue; // not a party to this contract, so its silence binds nothing
            }

            // The version held and the latest action per key, from one read of the subject's
            // ledger for every key with an open window.
            $standing ??= $this->gate->standingFor($subject, $keys);
            $held = $standing['version'][$document->key] ?? null;

            // The version, not the major. The publisher refuses a deemed change on a major bump of a
            // contract, so every party already holds the change's major, and comparing majors hid
            // the banner from exactly the subjects whose silence the window turns into agreement.
            // Compared by order rather than for equality: a later version accepted in another
            // locale is not an older one.
            if ($held === null || version_compare($held, $document->version, '>=')) {
                continue; // subject already holds this version
            }

            // Cross-locale: an objection/termination rebuts the change (key, major), whichever
            // locale's banner it was exercised through, so it suppresses the banner everywhere.
            if ($this->hasAnswered($subject, $document, $standing['latest'][$document->key]['action'] ?? null)) {
                continue; // the subject already objected or terminated
            }

            $deemed[] = $document;
        }

        return $deemed;
    }

    /**
     * Deemed-consent changes whose objection window has closed and which have not taken effect yet, for a party
     * whose last word on the document does not answer the change ({@see hasAnswered()}).
     *
     * The notice names two rights with two dates: the objection until the deadline, and the free termination until
     * the change takes effect, which the publisher always puts after the deadline. Between the two only the
     * termination is left, and {@see deemedDocumentsFor()} no longer lists the change: its window is closed, and a
     * party who stayed silent holds the version once `legal-consent:close-objection-windows` booked the agreement.
     * So a party is anyone who holds the contract here, whichever version. One who holds the change itself agreed to it
     * before their last word, and an objection does not undo that agreement, so the termination stays. Whether the notice
     * named it at all is the caller's question ({@see FreeTermination}).
     *
     * @return list<LegalDocument>
     */
    public function terminationOnlyDocumentsFor(Model $subject, ?string $locale = null, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        $closed = $this->cache()->announcedChangesFor($locale ?? $this->defaultLocale)
            ->filter(
                fn (LegalDocument $document): bool => $document->notice_mode === NoticeMode::DeemedConsent
                    && $this->announced($document, $now)
                    && $document->objection_deadline instanceof CarbonImmutable
                    && $document->objection_deadline->lessThanOrEqualTo($now)
                    && $document->enforce_from instanceof CarbonImmutable
                    && $document->enforce_from->greaterThan($now)
            );

        if ($closed->isEmpty()) {
            return [];
        }

        $standing = $this->gate->standingFor($subject, $this->keysOf($closed));
        $holdings = ConsentGate::holdingsOf($standing);
        $documents = [];

        foreach ($closed as $document) {
            if (! isset($holdings[$document->key])) {
                continue; // not a party to this contract, or no longer one
            }

            $held = $standing['version'][$document->key] ?? null;
            $agreed = $held !== null && version_compare($held, $document->version, '>=');

            if (! $agreed && $this->hasAnswered($subject, $document, $standing['latest'][$document->key]['action'] ?? null)) {
                continue;
            }

            $documents[] = $document;
        }

        return $documents;
    }

    /**
     * Whether the subject's last word on the document answers the change, so that nothing is left to
     * object to.
     *
     * A termination does. An objection does where one of theirs keeps them out of the change
     * ({@see DeemedAcceptanceDecision::latestThatCounts()}). One that answered no change hides nothing:
     * silence binds the party as if they had not declared it. That holds on the page of every language, also
     * of one in which they did not accept the contract again after ending it, because an objection counts
     * whatever page it is declared on.
     * Asked only where the last action is an objection, because it costs a read of its own and the banner
     * runs on every page render.
     *
     * @param  string|null  $latest  the subject's latest action on the document, in any language
     */
    private function hasAnswered(Model $subject, LegalDocument $document, ?string $latest): bool
    {
        if ($latest !== ConsentAction::Objected->value) {
            return $latest === ConsentAction::Terminated->value;
        }

        return new DeemedAcceptanceDecision()->latestThatCounts($subject, $document)?->action === ConsentAction::Objected;
    }

    /**
     * All three banner datasets for a subject in one call — the re-consent countdown, the
     * info-only heads-up, and the deemed-consent objection window — so a single banner view
     * can render whichever apply.
     *
     * @return array{reconsent: list<array<string, mixed>>, informational: list<array<string, mixed>>, deemed: list<array<string, mixed>>}
     */
    public function forSubject(Model $subject, ?string $locale = null, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $locale ??= $this->defaultLocale;

        // The two per-subject banners share one read of the subject's holdings, for the keys either
        // of them asks about and no others: this runs on every authenticated render, for as long as
        // a window is open. Still lazy — with both windows closed nothing is read, so the common
        // "nothing pending" render stays query-free.
        $keys = $this->keysOf($this->upcomingReconsentFor($subject, $locale, $now)->concat($this->upcomingDeemed($locale, $now)));
        $accepted = $keys === [] ? null : $this->gate->currentHoldings($subject, $keys);

        // An info-only change applies to every party alike, so its heads-up is not per subject in
        // itself. A document another model concludes has other parties, though, and its heads-up is
        // left to the banner of that model rather than shown to every person.
        $informational = [];

        foreach ($this->informationalFor($locale, $now) as $item) {
            if (ConcludingParty::includes($subject, $item['key'])) {
                $informational[] = $item;
            }
        }

        return [
            'reconsent' => $this->pendingFor($subject, $locale, $now, $accepted),
            'informational' => $informational,
            'deemed' => $this->deemedFor($subject, $locale, $now, $accepted),
        ];
    }

    /**
     * The open re-consent windows of the documents that bind the subject ({@see ConcludingParty}).
     *
     * The deemed-consent windows need no such filter: that banner only ever reaches a party that
     * already holds the contract.
     *
     * @return SupportCollection<int, LegalDocument>
     */
    private function upcomingReconsentFor(Model $subject, string $locale, CarbonImmutable $now): SupportCollection
    {
        return $this->upcomingReconsent($locale, $now)
            ->filter(static fn (LegalDocument $document): bool => ConcludingParty::includes($subject, $document->key))
            ->values();
    }

    /**
     * The documents whose re-consent window is open: announced, and not yet in force.
     *
     * @return SupportCollection<int, LegalDocument>
     */
    private function upcomingReconsent(string $locale, CarbonImmutable $now): SupportCollection
    {
        return $this->resolvedFor($locale)
            // The re-consent a document asks for is its major's: an editorial fix or an info-only
            // change published inside the major keeps the countdown of the version that opened it.
            // A document whose major asks for none stays itself, and the filter drops it.
            ->map(fn (LegalDocument $document): LegalDocument => $this->cache()->gatingVersionOf($document) ?? $document)
            ->filter(
                fn (LegalDocument $document): bool => ! $document->requires_explicit_optin
                    && $document->requires_reconsent
                    && $this->announced($document, $now)
                    && $document->enforce_from instanceof CarbonImmutable
                    && $document->enforce_from->greaterThan($now)
            );
    }

    /**
     * The deemed-consent changes whose objection window is open: announced, and the deadline not
     * passed.
     *
     * @return SupportCollection<int, LegalDocument>
     */
    private function upcomingDeemed(string $locale, CarbonImmutable $now): SupportCollection
    {
        // An objection window stays open until its own deadline, also once a later version of the
        // document has been published, so one document can have several open at once.
        return $this->cache()->announcedChangesFor($locale)
            ->filter(
                fn (LegalDocument $document): bool => $document->notice_mode === NoticeMode::DeemedConsent
                    && $this->announced($document, $now)
                    && $document->objection_deadline instanceof CarbonImmutable
                    && $document->objection_deadline->greaterThan($now)
            );
    }

    /**
     * The headline of each document's published change description, keyed by document id.
     *
     * @param  iterable<LegalDocument>  $documents
     * @return array<int, string>
     */
    private function headlinesOf(iterable $documents): array
    {
        $ids = [];

        foreach ($documents as $document) {
            $id = $document->getKey();

            if (is_int($id)) {
                $ids[] = $id;
            }
        }

        return app(ChangeItemsAuthor::class)->headlines($ids);
    }

    /**
     * @param  array<int, string>  $headlines
     */
    private function headlineOf(array $headlines, LegalDocument $document): ?string
    {
        $id = $document->getKey();

        return is_int($id) ? ($headlines[$id] ?? null) : null;
    }

    /**
     * The distinct keys of a set of documents, which is all a holdings read is filtered on.
     *
     * @param  SupportCollection<int, LegalDocument>  $documents
     * @return list<string>
     */
    private function keysOf(SupportCollection $documents): array
    {
        return array_values(array_unique($documents->map(fn (LegalDocument $document): string => $document->key)->all()));
    }

    /**
     * The document set a subject reading this locale is held to: the request locale, plus every
     * mandatory document resolved through the locale chain
     * ({@see EnforceableDocumentCache::resolvedFor()}), taken from the publish-invalidated cache
     * the package already maintains. On a warm cache in a store that is not the database (redis,
     * memcached, file, array), the banner's three global lookups cost no database query, instead of
     * three uncached `legal_documents` reads on every authenticated render. On the
     * framework-default `database` cache store the reads move to the cache table rather than
     * disappearing: the first read of each cached set in a request is a cache-table SELECT, and the
     * per-request memo answers every lookup after it. Point `LEGAL_CONSENT_CACHE_STORE` at a store
     * that is not the database for the full saving. The time filtering stays in memory: the
     * announce/enforce windows move on a clock, so caching an already-filtered set would need a TTL
     * short enough to be pointless.
     *
     * @return Collection<int, LegalDocument>
     */
    private function resolvedFor(string $locale): Collection
    {
        return $this->cache()->resolvedFor($locale);
    }

    private function cache(): EnforceableDocumentCache
    {
        return app(EnforceableDocumentCache::class);
    }

    /** Whether the document's announce window has opened. */
    private function announced(LegalDocument $document, CarbonImmutable $now): bool
    {
        return $document->announce_from instanceof CarbonImmutable
            && $document->announce_from->lessThanOrEqualTo($now);
    }
}
