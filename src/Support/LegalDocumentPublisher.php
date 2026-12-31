<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Pushery\LegalConsent\Content\Document;
use Pushery\LegalConsent\Content\Drivers\MarkdownFilesDriver;
use Pushery\LegalConsent\Content\LegalDocumentSource;
use Pushery\LegalConsent\Content\RenderPipeline;
use Pushery\LegalConsent\Content\SourceFactory;
use Pushery\LegalConsent\Enums\DocumentType;
use Pushery\LegalConsent\Enums\LeadTimeBasis;
use Pushery\LegalConsent\Enums\LeadTimeSpan;
use Pushery\LegalConsent\Enums\NoticeMode;
use Pushery\LegalConsent\Enums\PublishRefusal;
use Pushery\LegalConsent\Events\LegalDocumentPublished;
use Pushery\LegalConsent\Exceptions\LeadTimeTooShortException;
use Pushery\LegalConsent\Exceptions\LegalPublishRefused;
use Pushery\LegalConsent\Exceptions\NoticeTimelineInvertedException;
use Pushery\LegalConsent\Models\LegalDocument;

/**
 * Freezes the current source text of a document into a new, immutable, active
 * `legal_documents` version — the artifact the gate enforces and the ledger snapshots.
 *
 * The change's notice mode (see NoticeMode) is a required human decision, never inferred.
 * Publish-time guards fail loud on a legally impossible combination — a deemed consent on
 * a privacy notice, a hard-blocking re-consent on a privacy notice, a material contract or
 * consent change smuggled in under a non-gating mode — because a silent mis-classification
 * is a legal error, not a cosmetic one. Re-publishing the same version with identical
 * content is a no-op; with different content it is refused (bump the version instead).
 */
final readonly class LegalDocumentPublisher
{
    /** Minimum days between announcement and enforcement for a material change. */
    public const int MATERIAL_MIN_LEAD_DAYS = 60;

    /**
     * The statutory floor for a payment framework contract: § 675g Abs. 1 BGB / Art. 54 PSD2 fix
     * two months. Unlike the § 308 Nr. 5 / § 327r "angemessene Frist" (unquantified, so its
     * default is tunable), this one is law — neither config nor a per-document override may go
     * below it.
     */
    public const int PSD2_STATUTORY_MIN_LEAD_DAYS = 60;

    /** Suggested minimum for a scheduled minor change (not enforced — minors never gate). */
    public const int MINOR_MIN_LEAD_DAYS = 14;

    /** The width of `legal_documents.change_class`, the column a change class is frozen into. */
    public const int CHANGE_CLASS_MAX_LENGTH = 48;

    /** The regimes a change may declare; an unknown one would fail open onto a tunable default. */
    public const array REGIMES = ['bgb_agb', 'psd2_675g', 'dcd_327r', 'gdpr', 'p2b', 'eecc'];

    /**
     * Which `notice_periods` key each regime resolves its advance-notice period from, or null when
     * the regime sets no separate period of its own.
     *
     * Total over {@see REGIMES} on purpose, and held that way by a test. The original defect was
     * that four period keys sat in a published config file with no reader at all: an operator who
     * raised `p2b_standstill_days` because their contract demanded it changed nothing, and nothing
     * said so. A partial map would let the next regime arrive the same way, so a regime with no
     * period has to say `null` here rather than be absent.
     *
     * The two nulls are decisions, not gaps:
     *  - `bgb_agb` — § 308 Nr. 5's "angemessene Frist" is the mode benchmark below; a second
     *    number would be the same rule written twice.
     *  - `dcd_327r` — § 327r Abs. 2 requires notice "within a reasonable period before" and fixes
     *    no number. `dcd_termination_days` is not that number: it is the 30-day free-termination
     *    window of § 327r Abs. 3, which runs from the later of notice and modification, so reading
     *    it as a lead time would assert a statutory advance period that does not exist.
     */
    private const array REGIME_PERIOD_KEYS = [
        'bgb_agb' => null,
        'psd2_675g' => 'psd2_min_days',
        'dcd_327r' => null,
        'gdpr' => 'privacy_advance_days',
        'p2b' => 'p2b_standstill_days',
        'eecc' => 'eecc_min_days',
    ];

    /**
     * Regimes whose advance-notice period is fixed by law. Config and a per-document override may
     * lengthen one, never shorten it — the same rule PSD2 already had, applied to the two other
     * regimes that quantify their own minimum.
     *
     * `gdpr` is deliberately absent: WP260's "well in advance" is guidance, not a number, so its
     * default is a sane one and an operator may tune it down.
     */
    private const array STATUTORY_FLOORS = [
        'psd2_675g' => self::PSD2_STATUTORY_MIN_LEAD_DAYS, // § 675g Abs. 1 BGB / Art. 54 PSD2 — two months
        'p2b' => 15,                                       // Reg. (EU) 2019/1150 Art. 3(2) — at least 15 days
        'eecc' => 30,                                      // Dir. (EU) 2018/1972 Art. 105(4) — not less than one month
    ];

    /**
     * The regimes whose statutory period the law counts in calendar months, not days.
     *
     * Two calendar months are 59 to 62 days and one is 28 to 31, so the day counts above fall short
     * of the law whenever the months before the end have 31 days: a payment change announced on
     * 2027-07-03 for 2027-09-01 has 60 days, and two months before 2027-09-01 is 2027-07-01. These
     * regimes are therefore also checked on the calendar, and the day count stays the floor that
     * config and an override are measured against.
     */
    private const array STATUTORY_MONTHS = [
        'psd2_675g' => 2, // § 675g Abs. 1 BGB / Art. 54 PSD2
        'eecc' => 1,      // Dir. (EU) 2018/1972 Art. 105(4)
    ];

    /**
     * @param  array<string, array<string, mixed>>  $documents
     */
    public function __construct(
        private SourceFactory $sources,
        private RenderPipeline $pipeline,
        private array $documents,
        private ChangeItemsFreezer $changeItems = new ChangeItemsFreezer,
    ) {}

    /**
     * Backward-compatible entry point: a boolean materiality flag, mapped to a notice
     * mode (true -> active re-consent, false -> silent editorial). Pre-v0.3.0 callers and
     * the `--material` / `--editorial` command path keep working unchanged.
     */
    public function publish(
        string $key,
        string $locale,
        bool $isMaterial,
        ?CarbonImmutable $announceAt = null,
        ?CarbonImmutable $enforceAt = null,
    ): LegalDocument {
        return $this->publishWithMode(
            $key,
            $locale,
            NoticeMode::fromLegacyReconsent($isMaterial),
            announceAt: $announceAt,
            enforceAt: $enforceAt,
        );
    }

    /**
     * Resolve and render what a publish would freeze, writing nothing.
     *
     * It lives here rather than in the command because the source factory does: a caller that
     * resolved its own factory would read a different source than the publish it is previewing,
     * and a dry run whose answer comes from somewhere else than the real run is worse than none.
     * Every exception the real path raises on resolution raises here too, unchanged — that is
     * what makes "it would fail" a finding a dry run can report.
     */
    public function preview(string $key, string $locale): Document
    {
        return $this->pipeline->process($this->sources->for($key)->resolve($key, $locale));
    }

    /**
     * The resolved source behind a document key.
     *
     * Exposed so a caller can ask what kind of source it is without building a second factory.
     * The bulk publish needs it to tell an unwritten draft from a missing file — both raise the
     * same exception, so the answer is on the source, not on the failure. Going through the
     * publisher rather than resolving a factory from the container is what keeps that answer
     * consistent with the source the publish itself used.
     */
    public function sourceFor(string $key): LegalDocumentSource
    {
        return $this->sources->for($key);
    }

    /**
     * Freeze a new version under an explicit notice mode plus its change-class metadata.
     *
     * Its guards are also the dry run's guards — see {@see previewWithMode}, which runs this
     * method's checks in this method's order and writes nothing.
     *
     * @param  list<string>  $releasedTogether  the locales an atomic release publishes in the same transaction
     */
    public function publishWithMode(
        string $key,
        string $locale,
        NoticeMode $mode,
        ?string $changeClass = null,
        ?string $regime = null,
        ?CarbonImmutable $announceAt = null,
        ?CarbonImmutable $enforceAt = null,
        ?CarbonImmutable $objectionDeadline = null,
        bool $offersTermination = false,
        bool $keepsUnmodified = false,
        ?Document $prerendered = null,
        array $releasedTogether = [],
    ): LegalDocument {
        $this->assertRequestCoherent($key, $locale, $mode, $regime, $changeClass);

        // The presentation re-render is the one caller that hands a document in, and it has to:
        // it publishes the active version's text under the next PATCH, so the version it freezes is
        // one the source does not declare. It renders through this publisher's own preview() and
        // changes nothing but the number, which is what keeps "the dry run reads the same source as
        // the real run" true. Every guard below runs over it unchanged.
        $rendered = $prerendered ?? $this->preview($key, $locale);
        $type = $this->typeFor($key);

        // The guards read the versions this publish is about to change, so they run under the lock
        // the write takes, inside the same transaction. Read before the lock, two writers of one key
        // could both pass them against the same active version, and the later one would deactivate a
        // higher version the earlier had just activated. The source is rendered above, outside the
        // lock: it reads no version and can be slow.
        //
        // The lock is taken outside the transaction and the transaction is opened inside it, as
        // LegalDocumentReleaser does. `LegalDocument::activate()` skips its own lock while a
        // transaction is open, because whoever opened it holds the lock; a transaction opened before
        // the lock would leave the activation unserialized.
        //
        // serializeUnlessOwned() rather than serialize(): a multi-locale release calls this method
        // while it holds the lock under the same name, and a Laravel lock is not reentrant, so a
        // second instance could only wait out its timeout and throw. The annotation carries what the
        // signature cannot, the shape the callback returns.
        /** @var array{0: LegalDocument, 1: bool} $outcome */
        $outcome = ActivationLock::serializeUnlessOwned($key, 'a publish', fn (): array => DB::transaction(
            fn (): array => $this->publishUnderLock(
                $key, $locale, $mode, $type, $rendered, $releasedTogether, $changeClass, $regime,
                $announceAt, $enforceAt, $objectionDeadline, $offersTermination, $keepsUnmodified,
            ),
        ));

        [$document, $created] = $outcome;

        // A version that already existed was published before, and announces nothing new.
        if ($created) {
            event(new LegalDocumentPublished($document));
        }

        return $document;
    }

    /**
     * The guards and the write of {@see publishWithMode()}, under the activation lock and inside one
     * transaction.
     *
     * @param  list<string>  $releasedTogether
     * @return array{0: LegalDocument, 1: bool} the version, and whether this call created it
     */
    private function publishUnderLock(
        string $key,
        string $locale,
        NoticeMode $mode,
        DocumentType $type,
        Document $rendered,
        array $releasedTogether,
        ?string $changeClass,
        ?string $regime,
        ?CarbonImmutable $announceAt,
        ?CarbonImmutable $enforceAt,
        ?CarbonImmutable $objectionDeadline,
        bool $offersTermination,
        bool $keepsUnmodified,
    ): array {
        $rendered = $this->withSourceCountedVersion($key, $locale, $rendered);

        $this->assertVersionPublishable($key, $locale, $mode, $type, $rendered, $releasedTogether);

        $existing = $this->existingVersion($key, $locale, $rendered->version);

        if ($existing instanceof LegalDocument) {
            $this->assertRepublishable($existing, $mode, $rendered, $key, $locale);

            if (! $existing->is_active) {
                $existing->activate();
            }

            return [$existing, false];
        }

        if ($this->isMajorBump($key, $locale, $rendered)) {
            $this->assertMajorBumpMode($mode, $type, $rendered->version, $key, $locale);
        } else {
            $this->assertGatingModeRaisesTheMajor($mode, $type, $rendered->version, $rendered->majorVersion, $key, $locale);
        }

        $now = CarbonImmutable::now();

        // A re-freeze must not consume the draft that describes the next change. The freezer moves
        // the working row onto the version it publishes rather than copying it, so a presentation
        // re-render would carry away a description written for a text change not yet published,
        // and that publish would then go out without one.
        $describesNoChange = $this->describesNoChange($mode, $key, $locale, $rendered);

        [$announce, $enforce] = $this->assertedSchedule($key, $locale, $mode, $regime, $rendered, $announceAt, $enforceAt, $objectionDeadline, $now);

        // The row and its activation are one act: persisted and activated in the transaction above, a
        // version whose activation fails leaves no inactive row behind, which no later publish of the
        // same number could replace.
        $document = LegalDocument::model()::query()->forceCreate([
            'key' => $key,
            'type' => $type,
            'requires_explicit_optin' => $type->requiresExplicitOptin(),
            'locale' => $locale,
            'version' => $rendered->version,
            'major_version' => $rendered->majorVersion,
            'minor_version' => $rendered->minorVersion,
            'patch_version' => $rendered->patchVersion,
            'title' => $rendered->title,
            'content_format' => 'html',
            'content' => $rendered->html,
            'content_hash' => $rendered->contentHash,
            // What this HTML was made from, and what made it. A later run compares both
            // against the live source to say whether the TEXT moved or only its rendering;
            // see LegalDriftChecker. Both are proof columns and frozen from here on.
            'source_hash' => $rendered->sourceHash,
            'render_fingerprint' => $rendered->renderFingerprint,
            'ui_wording' => $rendered->uiWording,
            'source_driver' => $this->sourceNameFor($key),
            'source_reference' => $rendered->sourceRef,
            // The version as the source counts it, beside the SemVer one. Frozen like the rest, and
            // copied onto every consent given to this version.
            'source_version' => $rendered->sourceVersion,
            'notice_mode' => $mode,
            'requires_reconsent' => $mode->gates(),
            'change_class' => $changeClass,
            'regime' => $regime,
            // Floored at zero, because this is the period that was granted and a granted period is
            // never negative. The guard above rules out an inverted timeline; what remains is the
            // immediate publish whose effective date is already past, where the honest answer is
            // "no grace at all" rather than a negative count of days. The column sits outside
            // MUTABLE_AFTER_PUBLISH, so whatever lands here is frozen — and it is the number a
            // consumer's compliance report reads back as the notice period.
            'notice_period_days' => max(0, (int) round($announce->diffInDays($enforce))),
            // The objection period each recipient is owed, as this version is published under it.
            // `legal-consent:close-objection-windows` measures it again from the day each notice
            // was delivered ({@see leavesObjectionPeriod()}). Null for every other mode, since no
            // other mode lets silence bind anybody.
            'objection_min_days' => $mode === NoticeMode::DeemedConsent ? $this->minLeadDays($mode, $regime, $key) : null,
            'offers_termination' => $offersTermination,
            'keeps_unmodified_offered' => $keepsUnmodified,
            'is_active' => false,
            'published_at' => $now,
            'announce_from' => $announce,
            'enforce_from' => $enforce,
            'objection_deadline' => $objectionDeadline,
        ]);

        // Freeze the operator's description of this change onto this version, before the row
        // goes active. No new parameter: the freezer finds the draft by (key, locale,
        // tenant), so the signature stays as it is and no caller has to learn
        // about the feature to keep working. Absence is not an error — see ChangeItemsFreezer.
        if (! $describesNoChange) {
            $this->changeItems->freeze($document, $this->sources->for($key)->fingerprint($key, $locale));
        }

        $document->activate();

        return [$document, true];
    }

    /**
     * What {@see publishWithMode} would freeze, with every one of its guards applied and nothing
     * written.
     *
     * The signature is the real one deliberately, argument for argument, so a caller previews the
     * publish it is about to make rather than an approximation of it — `--regime` and `--enforce-at`
     * decide whether a run is refused, so a preview that cannot receive them cannot answer for it.
     * `$changeClass`, `$offersTermination` and `$keepsUnmodified` are frozen onto the row and
     * decide nothing, so nothing here reads them; they are accepted so the call site stays a
     * mirror of the publish and a future guard over one of them needs no new signature.
     *
     * The guards may not be rebuilt in a command. Every one of them is a legal rule — which
     * locales exist, which notice mode a document type can carry, what a statutory advance period
     * is — and a second copy of a legal rule is a second answer to it, diverging silently from the
     * moment one side is amended. That is why this lives beside the real path and calls the same
     * private methods, rather than being a checklist a caller assembles.
     *
     * The identical-content case returns rather than throws, because the real run does not refuse
     * it either: it returns the existing row untouched. A dry run that invented a refusal there
     * would be as misleading as one that promised a publish the real run refuses.
     *
     * `$releasedTogether` is the publish's own, for the same reason: a preview of one locale of a
     * joint release would otherwise report the refusal the joint release does not have.
     *
     * @param  list<string>  $releasedTogether  the locales the previewed publish releases in one transaction
     */
    public function previewWithMode(
        string $key,
        string $locale,
        NoticeMode $mode,
        ?string $changeClass = null,
        ?string $regime = null,
        ?CarbonImmutable $announceAt = null,
        ?CarbonImmutable $enforceAt = null,
        ?CarbonImmutable $objectionDeadline = null,
        bool $offersTermination = false,
        bool $keepsUnmodified = false,
        array $releasedTogether = [],
    ): Document {
        $this->assertRequestCoherent($key, $locale, $mode, $regime, $changeClass);

        $rendered = $this->withSourceCountedVersion($key, $locale, $this->preview($key, $locale));
        $type = $this->typeFor($key);

        $this->assertVersionPublishable($key, $locale, $mode, $type, $rendered, $releasedTogether);

        $existing = $this->existingVersion($key, $locale, $rendered->version);

        if ($existing instanceof LegalDocument) {
            $this->assertRepublishable($existing, $mode, $rendered, $key, $locale);

            return $rendered;
        }

        if ($this->isMajorBump($key, $locale, $rendered)) {
            $this->assertMajorBumpMode($mode, $type, $rendered->version, $key, $locale);
        } else {
            $this->assertGatingModeRaisesTheMajor($mode, $type, $rendered->version, $rendered->majorVersion, $key, $locale);
        }

        $this->assertedSchedule($key, $locale, $mode, $regime, $rendered, $announceAt, $enforceAt, $objectionDeadline, CarbonImmutable::now());

        return $rendered;
    }

    /**
     * The guards that need no rendered text — so a typo in a locale or a regime is refused before
     * a source is read.
     */
    private function assertRequestCoherent(string $key, string $locale, NoticeMode $mode, ?string $regime, ?string $changeClass): void
    {
        $this->assertLocaleSupported($locale);
        $this->assertRegimeKnown($regime, $key);
        $this->assertRegimeCoherentWithMode($regime, $mode, $key);
        $this->assertChangeClassFits($changeClass, $key);
    }

    /**
     * The change class is frozen onto the row as given. Longer than its column, it would be kept by
     * SQLite and refused by PostgreSQL and MySQL as a database error, so it is refused here, with a
     * reason a screen can word, on every engine.
     */
    private function assertChangeClassFits(?string $changeClass, string $key): void
    {
        if ($changeClass === null || mb_strlen($changeClass) <= self::CHANGE_CLASS_MAX_LENGTH) {
            return;
        }

        $length = mb_strlen($changeClass);

        throw LegalPublishRefused::because(
            PublishRefusal::ChangeClassTooLong,
            "The change class for '{$key}' is {$length} characters long; the column it is frozen into holds ".self::CHANGE_CLASS_MAX_LENGTH.'. Use a shorter class.',
            ['length' => $length, 'max' => self::CHANGE_CLASS_MAX_LENGTH],
        );
    }

    /**
     * The guards over the rendered version, all of which run before the identical-content
     * short-circuit: an early return must never become a path around them (re-publishing unchanged
     * text under a deemed-consent mode would otherwise skip "deemed consent is contract-only"
     * entirely).
     *
     * The downgrade refusal belongs here for a sharper reason. The `$existing` branch re-activates
     * an inactive matching row, so an inactive lower version whose row still exists (v1 after v2
     * went active) would otherwise be silently re-activated — retroactively un-gating everyone.
     * The plain `>` major check runs only after that branch has already returned, so it never
     * guards this vector. Version is monotonic by design; a revert is a new, higher version
     * carrying the old text, never a re-activation of an old row.
     *
     * @param  list<string>  $releasedTogether  the locales published in the same atomic release
     */
    private function assertVersionPublishable(string $key, string $locale, NoticeMode $mode, DocumentType $type, Document $rendered, array $releasedTogether = []): void
    {
        $this->assertModeAllowedForType($mode, $type, $key);
        $this->assertModeConsistentAcrossLocales($mode, $key, $locale, $rendered, $releasedTogether);
        $this->assertNotDowngrade($key, $locale, $rendered);
        $this->assertTitled($key, $locale, $rendered);
    }

    /**
     * Refuse a version whose heading would be nothing but its key.
     *
     * The heading is frozen into the version with its text and shown above it. A source names a
     * document by its key where nothing else names it: the drafts store when the titles catalog has
     * no line for it, a Markdown file without `title:` in its front matter. A document the
     * application registers itself starts out that way, and published like that a data processing
     * agreement would be headed "dpa" for as long as the version is in force, in every language. A
     * key the titles catalog names as the heading itself is taken as meant.
     */
    private function assertTitled(string $key, string $locale, Document $rendered): void
    {
        if ($rendered->title !== $key || DocumentTitle::declared($key, $locale) !== null) {
            return;
        }

        $catalog = "lang/vendor/legal-consent/{$locale}/titles.php";
        $where = $this->sourceFor($key) instanceof MarkdownFilesDriver
            ? 'Give it one as `title:` in the front matter of its Markdown file'.(is_string($rendered->sourceRef) ? " ({$rendered->sourceRef})" : '')
            : "Give it one in {$catalog}: '{$key}' => '…'";

        throw LegalPublishRefused::because(
            PublishRefusal::TitleIsTheKey,
            "'{$key}' has no title in '{$locale}', so it would be published with its key as its heading, and the heading is frozen into the version. {$where}.",
            ['language' => $locale, 'key' => $key, 'path' => $catalog],
        );
    }

    /**
     * The rendered document under the SemVer version it publishes as, when its source counts its
     * versions itself and gave no SemVer one.
     *
     * A source version already on file maps back onto the row it was published as, the newest
     * patch of it, so publishing an unchanged text again is the identical-content case it is for
     * every other source, and a changed text under a version the source counted already is refused
     * by {@see assertRepublishable()}. A new source version takes the next minor of the active
     * major, and the first one 1.0.0. A minor raises nobody's consent, which is what a version
     * that only counts revisions means. A change that has to ask everybody again is still a major
     * the source states, under the guards a major has.
     *
     * Version 0.0.0 is what the pipeline gives a document without a SemVer version, and the one
     * `legal-consent:verify-documents` reports as a placeholder, so here it stands for none.
     */
    private function withSourceCountedVersion(string $key, string $locale, Document $rendered): Document
    {
        if ($rendered->sourceVersion === null || $rendered->version !== '0.0.0') {
            return $rendered;
        }

        $published = LegalDocument::model()::query()
            ->where('key', $key)
            ->where('locale', $locale)
            ->where('source_version', $rendered->sourceVersion)
            ->orderByDesc('major_version')
            ->orderByDesc('minor_version')
            ->orderByDesc('patch_version')
            ->first();

        if ($published instanceof LegalDocument) {
            return $rendered->withVersion($published->major_version, $published->minor_version, $published->patch_version);
        }

        $major = $this->activeMajor($key, $locale) ?? 1;

        $highestMinor = LegalDocument::model()::query()
            ->where('key', $key)
            ->where('locale', $locale)
            ->where('major_version', $major)
            ->max('minor_version');

        return $rendered->withVersion($major, is_numeric($highestMinor) ? (int) $highestMinor + 1 : 0, 0);
    }

    /** The row this version would collide with, if one is already on file. */
    private function existingVersion(string $key, string $locale, string $version): ?LegalDocument
    {
        return LegalDocument::model()::query()
            ->where('key', $key)
            ->where('locale', $locale)
            ->where('version', $version)
            ->first();
    }

    /**
     * Whether an existing row of the same version may be re-published over.
     *
     * Identical text is the only case that passes, and identical text under a different
     * classification is not a no-op: the notice mode decides the notice duty, so silently keeping
     * the old one would let an operator "fix" a mis-published editorial change into a
     * deemed-consent one, get a success message, and have no notice ever go out. A
     * re-classification needs a new version.
     */
    private function assertRepublishable(LegalDocument $existing, NoticeMode $mode, Document $rendered, string $key, string $locale): void
    {
        if ($existing->content_hash !== $rendered->contentHash && $rendered->sourceVersion !== null && $existing->source_version === $rendered->sourceVersion) {
            throw new LegalPublishRefused(
                "The source counts version '{$rendered->sourceVersion}' of '{$key}' ({$locale}) for a different text than the one published as {$existing->version}. A source version names one text, so a changed text needs a new one from the source."
            );
        }

        if ($existing->content_hash !== $rendered->contentHash) {
            throw new LegalPublishRefused(
                "Version {$rendered->version} of '{$key}' ({$locale}) already exists with different content — bump the version before publishing."
            );
        }

        if ($existing->noticeMode() !== $mode) {
            throw LegalPublishRefused::because(
                PublishRefusal::VersionTakenInAnotherMode,
                "Version {$rendered->version} of '{$key}' ({$locale}) already exists as {$existing->noticeMode()->value}; re-publishing identical content cannot re-classify it as {$mode->value} — bump the version before publishing.",
                ['version' => $rendered->version, 'language' => $locale],
            );
        }
    }

    /** Whether this version raises the major over the one currently active for (key, locale). */
    private function isMajorBump(string $key, string $locale, Document $rendered): bool
    {
        $previousMajor = $this->activeMajor($key, $locale);

        return $previousMajor !== null && $rendered->majorVersion > $previousMajor;
    }

    /** The major version active for (key, locale), or null before the first publication. */
    private function activeMajor(string $key, string $locale): ?int
    {
        $major = LegalDocument::model()::query()
            ->where('key', $key)
            ->where('locale', $locale)
            ->where('is_active', true)
            ->value('major_version');

        return is_numeric($major) ? (int) $major : null;
    }

    /**
     * The announcement and effective dates a publish would freeze, with every schedule guard
     * applied. Resolution and validation are one method because the guards run on the resolved
     * dates: a caller that resolved them itself and then asked for a check would be checking a
     * different schedule than the one that gets written.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function assertedSchedule(
        string $key,
        string $locale,
        NoticeMode $mode,
        ?string $regime,
        Document $rendered,
        ?CarbonImmutable $announceAt,
        ?CarbonImmutable $enforceAt,
        ?CarbonImmutable $objectionDeadline,
        CarbonImmutable $now,
    ): array {
        $chosenAnnounce = $announceAt ?? $rendered->announceAt;
        $announce = $chosenAnnounce ?? $now;
        $enforce = $enforceAt ?? $rendered->enforceAt ?? $now;

        // The timeline invariant, checked before the mode branches and therefore independent of
        // mode, regime and minimum lead time. Both branches below could be skipped entirely — the
        // deemed-consent one measures against the objection deadline rather than the effective
        // date, and the other runs only for a mode that owes notice and an effective date still in
        // the future — so an inverted timeline reached the insert with nothing having looked at it.
        //
        // Only an announcement the operator chose is refused, and the distinction is not
        // squeamishness: an effective date already in the past with no announcement date given is a
        // documented, supported publish ("an immediate gate with no grace" — an initial version, or
        // a change whose effective date was reached before it was published), and it is the
        // announcement that is defaulted there, not chosen. What has never been supported, and what
        // nothing refused, is an operator naming an announcement date after the effective date.
        if ($chosenAnnounce instanceof CarbonImmutable && $announce->greaterThan($enforce)) {
            throw NoticeTimelineInvertedException::for($key, $locale, $announce, $enforce);
        }

        // The periods run from the first day a notice can reach anyone. The dispatch sends
        // nothing before the version is published, so an announcement dated on an earlier day
        // means today and is measured from today: measured as written, a version published today
        // with an announcement two months back passed with its objection deadline already behind
        // it. A time earlier today stays as chosen, because the periods are counted in days.
        $today = $now->startOfDay();
        $earliestNotice = $announce->lessThan($today) ? $today : $announce;

        if ($mode === NoticeMode::DeemedConsent) {
            $deadline = $this->assertObjectionWindow($objectionDeadline, $enforce, $key);

            // For a deemed-consent change the statutory period is the objection window, not the
            // span to the effective date: the subject must have the full period to actually
            // object (§ 308 Nr. 5 lit. a BGB; § 675g Abs. 1 for a payment contract). Measuring
            // to enforce_from would let a 61-day announce→enforce span ship a one-day window to
            // object. It is also never waived for an "immediate" publish — silence cannot bind
            // without a real chance to object, so there is no exemption here.
            $minDays = $this->minLeadDays($mode, $regime, $key);

            if ($earliestNotice->addDays($minDays)->greaterThan($deadline)) {
                // The span ends at the objection deadline here, and saying so is the whole of
                // this argument: the refusal used to name this date 'enforcement', so an
                // operator moved the enforcement date — which was never the problem — and got
                // refused again with the same number.
                throw LeadTimeTooShortException::for($key, $minDays, $earliestNotice, $deadline, LeadTimeSpan::ObjectionDeadline);
            }

            $calendarDays = $this->calendarShortfall($regime, $earliestNotice, $deadline);

            if ($calendarDays !== null) {
                throw LeadTimeTooShortException::for($key, $calendarDays, $earliestNotice, $deadline, LeadTimeSpan::ObjectionDeadline);
            }
        } elseif ($mode->requiresNotice() && $enforce->greaterThan($now)) {
            // A change scheduled for a future enforcement date must give the minimum advance
            // period for its mode and regime between its (effective) announcement and enforcement.
            // Defaulting the announce date to now before comparing closes the bypass where
            // enforceAt is set but announceAt is omitted, and measuring from the earliest notice
            // closes the one where it is set to a day already past. An immediate publish
            // (enforcement now-or-past — e.g. an initial version) has no grace window.
            //
            // The condition used to be `$mode->gates()`, which is true for active re-consent only.
            // An info-only change therefore hit neither branch and got no advance check at all —
            // while NoticeMode's own docblock assigns P2B, DSA and EECC to exactly that mode. A
            // P2B change with three days' notice went through without a word, and Art. 3(3) makes
            // a change implemented that way void. `requiresNotice()` is the honest predicate: a
            // silent editorial change owes no notice and therefore no period, and everything else
            // does. A mode with no benchmark and a regime with no floor still resolves to 0, so
            // nothing that passed before now fails for a reason nobody declared.
            $minDays = $this->minLeadDays($mode, $regime, $key);

            // `> 0` and `>= 0` answer alike here. With `$minDays === 0` the comparison reduces to
            // `earliest notice > enforce`, and that is false in every state this branch can be
            // reached in:
            //
            //   - the branch itself requires `$enforce > $now`, so the start of today is below it,
            //     and
            //   - otherwise the earliest notice is the announcement, either `$now` (defaulted) or a
            //     date the operator chose, which the timeline invariant above already refused if it
            //     was after `$enforce`.
            //
            // The `> 0` says what it means: a mode and regime with no floor owes no period, so no
            // period is measured.
            if ($minDays > 0 && $earliestNotice->addDays($minDays)->greaterThan($enforce)) {
                throw LeadTimeTooShortException::for($key, $minDays, $earliestNotice, $enforce, LeadTimeSpan::Enforcement);
            }

            $calendarDays = $this->calendarShortfall($regime, $earliestNotice, $enforce);

            if ($calendarDays !== null) {
                throw LeadTimeTooShortException::for($key, $calendarDays, $earliestNotice, $enforce, LeadTimeSpan::Enforcement);
            }
        }

        // What is frozen is the announcement the periods were measured from. For a change that
        // takes effect later, a day already past means the first day a notice can reach anyone,
        // and storing it as written would freeze a period nobody was given: `notice_period_days`
        // is derived from these two dates, and a compliance report reads it as the period granted.
        // A version whose effective date has passed as well records the past, and keeps its dates.
        return [$enforce->greaterThan($now) ? $earliestNotice : $announce, $enforce];
    }

    /**
     * Refuse to publish a version strictly lower than the one currently active for
     * (key, locale). A downgrade is never a legitimate operation on a proof artifact: the
     * active version is the text the population is gated against, and re-activating an older
     * row would silently un-gate everyone who already accepted the newer major. Compared as a
     * (major, minor, patch) tuple; an equal version is not a downgrade (it is the identical-
     * version republish handled downstream), and there is intentionally no `--rollback` — a
     * revert publishes a higher version carrying the old text.
     */
    private function assertNotDowngrade(string $key, string $locale, Document $rendered): void
    {
        $active = LegalDocument::model()::query()
            ->select(['type', 'major_version', 'minor_version', 'patch_version', 'version'])
            ->where('key', $key)
            ->where('locale', $locale)
            ->where('is_active', true)
            ->first();

        if (! $active instanceof LegalDocument) {
            return;
        }

        // A binding document may never be reclassified as informational. Before that class
        // existed a type switch changed which duty applied; it could not remove the duty
        // altogether. Now it can: subjects have accepted v1 of the contract, the operator edits
        // `legal_basis` while tidying the registry, publishes v2 — and the gate silently stops
        // asking anyone, while the ledger still holds the old acceptances so nothing looks wrong.
        // This is the same class of silent legal downgrade the version check below prevents, and
        // it fails just as loudly. The reverse direction stays allowed: becoming stricter is safe.
        if ($active->type->isConsentBearing() && ! $this->typeFor($key)->isConsentBearing()) {
            throw LegalPublishRefused::because(
                PublishRefusal::BindingDocumentBecameInformational,
                "Cannot publish '{$key}' ({$locale}) as informational: its active version {$active->version} is a {$active->type->value} that subjects have been asked to accept. An informational page binds nobody, so this would silently remove the gate while their recorded acceptances stay on file. Publish it under its existing legal basis, or retire the document and register the page under a new key.",
                ['active_version' => (string) $active->version, 'language' => $locale],
            );
        }

        // PHP compares equal-length lists element by element, so this is a (major, minor,
        // patch) tuple comparison: true only when the incoming version is strictly lower.
        //
        // The model casts all three columns to `integer`, and the casts here restate that locally:
        // they are what this comparison requires, and without them the tuple would rest on a
        // `casts()` entry three files away. Drop one there and the tuple silently starts comparing
        // a string against an int.
        $current = [(int) $active->major_version, (int) $active->minor_version, (int) $active->patch_version];
        $incoming = [$rendered->majorVersion, $rendered->minorVersion, $rendered->patchVersion];

        if ($incoming < $current) {
            throw LegalPublishRefused::because(
                PublishRefusal::VersionLowerThanActive,
                "Cannot publish version {$rendered->version} of '{$key}' ({$locale}): it is lower than the active version {$active->version}. Versions are monotonic — publish a higher version carrying the reverted text instead of re-activating an old one.",
                ['version' => $rendered->version, 'active_version' => (string) $active->version, 'language' => $locale],
            );
        }
    }

    /**
     * One (key, major) is one change, so every locale of it must carry the same notice mode.
     *
     * Acceptance is identity-keyed — accepting `terms` major 2 in any language satisfies the gate
     * for `terms` major 2 everywhere. If the same major were DeemedConsent in one locale and
     * ActiveReconsent in another, a subject bound by silence in the first would silently satisfy
     * the hard re-consent gate of the second: a weaker proof standing in for a stronger one.
     *
     * The atomic releaser publishes its locales one after another inside one transaction, so the
     * first locale meets siblings still holding the version being replaced, under its old mode: a
     * major released as an active re-consent in `de` and `en`, then 1.1.0 as a deemed-consent
     * change, would be refused at `de`. So the releaser names the locales it publishes together,
     * and those are skipped: each is about to carry the incoming mode, and a failure at any of
     * them rolls all of them back. The per-locale CLI escape hatch names none, so it is still
     * checked against every sibling.
     *
     * A language `legal-consent.locales` no longer names cannot be published, while its active
     * version stays. A mode that asks for no agreement cannot stand in for a stronger one, so it is
     * compared with the listed languages only. A mode that asks for one is compared with every
     * active sibling, because a subject's agreement to this major may be on file there.
     *
     * @param  list<string>  $releasedTogether  the locales published in the same atomic release
     */
    private function assertModeConsistentAcrossLocales(NoticeMode $mode, string $key, string $locale, Document $rendered, array $releasedTogether = []): void
    {
        // A version that carries exactly the active version's text is not a change, so it has
        // nothing to be consistent with. The presentation re-render publishes the identical source
        // — proven by the hash, not by a flag a caller could assert — under the next patch and the
        // silent mode: no gate, no notice, nothing announced. Without this the fix would be
        // unreachable exactly where it is needed most, because a `terms` major that went out as
        // ActiveReconsent in every locale refuses a silent patch in any single one of them.
        //
        // Both halves are load-bearing. SilentEditorial alone would let an operator re-classify a
        // major one locale at a time; the hash alone would let an identical text go out as
        // DeemedConsent beside an ActiveReconsent sibling, which is the vector this guard exists
        // for. Together they describe a publish that changes nothing anybody could be bound by.
        if ($this->describesNoChange($mode, $key, $locale, $rendered)) {
            return;
        }

        $listed = DocumentMatrix::locales();

        $query = LegalDocument::model()::query()
            ->select(['locale', 'notice_mode', 'requires_reconsent'])
            ->where('key', $key)
            ->where('major_version', $rendered->majorVersion)
            ->whereNotIn('locale', [$locale, ...$releasedTogether])
            ->where('is_active', true);

        if (! $mode->asksForAgreement()) {
            $query->whereIn('locale', $listed);
        }

        $listedSiblings = [];
        $droppedInConflict = [];
        $blocking = null;

        foreach ($query->get() as $sibling) {
            $isListed = in_array($sibling->locale, $listed, true);

            if ($isListed) {
                $listedSiblings[] = $sibling->locale;
            }

            if ($sibling->noticeMode() === $mode) {
                continue;
            }

            $blocking ??= $sibling;

            if (! $isListed) {
                $droppedInConflict[] = "'{$sibling->locale}'";
            }
        }

        if (! $blocking instanceof LegalDocument) {
            return;
        }

        // A command that names a dropped language is refused, so it names the listed ones, and a
        // conflict with a dropped one leaves no command at all. Listing it again opens no way for an
        // active re-consent, which assertGatingModeRaisesTheMajor() refuses within the same major.
        $together = implode(',', array_unique([$locale, ...$releasedTogether, ...$listedSiblings]));
        $dropped = implode(', ', $droppedInConflict);

        $unreachable = "no publish reaches a language legal-consent.locales no longer names ({$dropped})";
        $nextMajor = 'publish the change as the next major version, which asks for an active re-consent.';

        $remedy = match (true) {
            $droppedInConflict === [] => "release every locale of a version with the same notice mode, together: `php artisan legal-consent:publish {$key} --locales={$together} {$this->consoleFlagFor($mode)}`, or Release in the admin screen for a text on the drafts store.",
            $mode === NoticeMode::ActiveReconsent => "{$unreachable}: {$nextMajor}",
            default => "{$unreachable}: add each one back there for this release and release every language together with the same notice mode, or {$nextMajor}",
        };

        throw LegalPublishRefused::because(
            PublishRefusal::ModeDiffersAcrossLanguages,
            "'{$key}' major {$rendered->majorVersion} is already active in '{$blocking->locale}' as {$blocking->noticeMode()->value}; publishing '{$locale}' as {$mode->value} would make one change bind by two different standards. Acceptance is identity-keyed, so the weaker one would satisfy the stronger one's gate — {$remedy}",
            ['major' => $rendered->majorVersion, 'other_language' => $blocking->locale, 'language' => $locale],
        );
    }

    /** The `legal-consent:publish` flag that classifies a change as this mode. */
    private function consoleFlagFor(NoticeMode $mode): string
    {
        return match ($mode) {
            NoticeMode::SilentEditorial => '--editorial',
            NoticeMode::InfoPush => '--info',
            NoticeMode::DeemedConsent => '--deemed',
            NoticeMode::ActiveReconsent => '--active',
        };
    }

    /**
     * Whether this publish carries no change at all: the active version's text, re-frozen under a
     * silent mode because its rendering moved.
     *
     * Both halves are load-bearing, and the proof is a hash rather than anything a caller asserts.
     * The mode alone would let an operator re-classify one locale of a major at a time; the hash
     * alone would let an identical text go out as DeemedConsent beside an ActiveReconsent sibling.
     * Together they describe a version nobody can be bound by differently than they already are.
     *
     * The comparison is between source hashes, never HTML — the re-render exists precisely because
     * the HTML differs. A row published before the package recorded a source hash answers false: it
     * cannot prove anything about its own text, and an unprovable claim must not open a guard.
     */
    private function describesNoChange(NoticeMode $mode, string $key, string $locale, Document $rendered): bool
    {
        return $mode === NoticeMode::SilentEditorial && $this->refreezesActiveText($key, $locale, $rendered);
    }

    /** Whether the live source is byte-for-byte the text the active version was rendered from. */
    private function refreezesActiveText(string $key, string $locale, Document $rendered): bool
    {
        $published = LegalDocument::model()::query()
            ->where('key', $key)
            ->where('locale', $locale)
            ->where('is_active', true)
            ->value('source_hash');

        return $rendered->sourceHash !== null && is_string($published) && $published === $rendered->sourceHash;
    }

    /**
     * The load-bearing legal invariants, enforced at publish time and independent of the
     * version bump: deemed consent lives only in the contract type, and a privacy notice is
     * never hard-blocked.
     */
    private function assertModeAllowedForType(NoticeMode $mode, DocumentType $type, string $key): void
    {
        // An informational page binds nobody, so every mode except the silent one describes an
        // audience that does not exist: there is no acceptance to deem, none to re-request, and
        // nobody "holds" the page to be notified about it — the notice sweeps resolve their
        // recipients from ledger rows, and this type never writes one. Publishing it is
        // making the current text live.
        if (! $type->isConsentBearing() && $mode !== NoticeMode::SilentEditorial) {
            throw new LegalPublishRefused(
                "'{$key}' is an informational page (Impressum, cookie policy) — it binds nobody, so it is published silently. Publish it with --editorial; there is no acceptance to deem or re-request, and no recipient to notify."
            );
        }

        // Zustimmungsfiktion (silence = consent) is lawful only for a contract/terms change
        // (§ 308 Nr. 5 BGB; BGH XI ZR 26/20). A privacy notice is acknowledged, and a real
        // consent can never be deemed (EDPB 05/2020 Rz. 79).
        if ($mode === NoticeMode::DeemedConsent && ! $type->allowsDeemedConsent()) {
            throw new LegalPublishRefused(
                "A deemed-consent (Zustimmungsfiktion) change is lawful only for a contract/terms document; '{$key}' is a {$type->value}. A privacy notice is acknowledged — publish it info-only; a consent is never deemed — publish it as active re-consent."
            );
        }

        // A privacy notice is information: it is acknowledged, never gated. Blocking access
        // to force acknowledgment is unlawful pressure (WP260 rev.01 Rz. 30-31); a material
        // privacy change is info-only.
        if ($mode === NoticeMode::ActiveReconsent && $type === DocumentType::PrivacyNotice) {
            throw new LegalPublishRefused(
                'A privacy notice is information — acknowledged, never gated. Publish a material privacy change info-only (a hard-blocking re-consent would unlawfully pressure the subject; WP260 rev.01 Rz. 30-31).'
            );
        }
    }

    /**
     * A major-version bump means the change is material. What "material" requires depends on
     * the type: a contract or consent change needs active re-consent before it applies
     * (silence cannot bind — BGH XI ZR 26/20); a privacy change is announced info-only, never
     * gated, but must not go out silently (WP260 rev.01 Rz. 29-31).
     */
    private function assertMajorBumpMode(NoticeMode $mode, DocumentType $type, string $version, string $key, string $locale): void
    {
        // A major bump means "material", and material is a statement about what the change asks
        // of a subject. An informational page asks nothing at any version, so there is no mode to
        // force here; assertModeAllowedForType has already pinned it to editorial.
        if (! $type->isConsentBearing()) {
            return;
        }

        if ($type === DocumentType::PrivacyNotice) {
            if ($mode !== NoticeMode::InfoPush) {
                throw new LegalPublishRefused(
                    "Version {$version} of '{$key}' ({$locale}) is a material privacy change (major bump) — publish it info-only so subjects are actively informed (WP260 rev.01 Rz. 29-31); it is never gated and never silent."
                );
            }

            return;
        }

        if (! $mode->gates()) {
            throw LegalPublishRefused::because(
                PublishRefusal::MajorNeedsReconsent,
                "Version {$version} of '{$key}' ({$locale}) increases the major version, which forces re-consent — publish it as an active re-consent. A material core change cannot ride on silence or mere information (BGH XI ZR 26/20).",
                ['version' => $version, 'language' => $locale],
            );
        }
    }

    /**
     * The converse of assertMajorBumpMode(): a mode that gates has to raise the major.
     *
     * The gate asks whether a subject holds the document's major version, so an active re-consent
     * published as a minor or a patch reaches nobody who accepted the current major. The row would
     * say a re-consent was requested, and no earlier acceptor would ever be asked for one. The first
     * publication of a key has no major anyone holds yet, and gating it is how the first acceptance
     * is collected, so it passes; a lower major is the monotonic check's refusal, not this one's.
     */
    private function assertGatingModeRaisesTheMajor(NoticeMode $mode, DocumentType $type, string $version, int $major, string $key, string $locale): void
    {
        if (! $mode->gates() || ! $type->isConsentBearing()) {
            return;
        }

        $activeMajor = $this->activeMajor($key, $locale);

        if ($activeMajor === null || $major !== $activeMajor) {
            return;
        }

        $next = $activeMajor + 1;

        throw LegalPublishRefused::because(
            PublishRefusal::GatingModeKeepsTheMajor,
            "Version {$version} of '{$key}' ({$locale}) keeps major {$activeMajor}, so an active re-consent would gate nobody who accepted it: the gate compares major versions. Publish it as {$next}.0.0 to ask for re-consent, or choose a mode that does not gate.",
            ['version' => $version, 'major' => $activeMajor, 'next' => "{$next}.0.0", 'language' => $locale],
        );
    }

    /**
     * The minimum advance period for a scheduled gating or deemed-consent change, resolved per
     * regime — never one global value.
     *
     * A per-document `min_lead_days` in the `documents` registry may raise a period but never
     * undercut a statutory floor: § 675g Abs. 1 BGB / Art. 54 PSD2 fix two months for a payment
     * framework contract, so that floor is a hard minimum, not a default a config can talk down.
     * The § 308 Nr. 5 / § 327r "angemessene Frist" is unquantified, so those defaults may be
     * tuned freely. Falls back to MATERIAL_MIN_LEAD_DAYS.
     */
    private function minLeadDays(NoticeMode $mode, ?string $regime, string $key): int
    {
        return $this->leadTime($mode, $regime, $key)->days;
    }

    /**
     * The shortest objection window a deemed-consent change to `$key` can have under `$regime`, and
     * the rule that sets it, for a screen that has to say so before anybody picks a date. The same
     * resolution the publish runs ({@see minLeadDays()}), so the two cannot name different numbers.
     */
    public function deemedLeadTime(string $key, ?string $regime): LeadTime
    {
        return $this->leadTime(NoticeMode::DeemedConsent, $regime, $key);
    }

    /**
     * The first objection deadline a deemed-consent change announced on `$announce` can have: the
     * first day the publish stops refusing, measured the way the publish measures it. An
     * announcement before today counts from today, and a regime that counts in calendar months is
     * held to them as well as to its days.
     */
    public function earliestObjectionDeadline(string $key, ?string $regime, CarbonImmutable $announce): CarbonImmutable
    {
        $today = CarbonImmutable::now()->startOfDay();
        $start = $announce->startOfDay()->lessThan($today) ? $today : $announce->startOfDay();
        $deadline = $start->addDays($this->minLeadDays(NoticeMode::DeemedConsent, $regime, $key));

        // Two calendar months are 59 to 62 days, so the day count can fall short of the months by up
        // to three days; the loop takes them one at a time and ends there.
        while ($this->calendarShortfall($regime, $start, $deadline) !== null) {
            $deadline = $deadline->addDay();
        }

        return $deadline;
    }

    /**
     * The minimum advance period for a mode, a regime and a document, with the rule that set it.
     */
    private function leadTime(NoticeMode $mode, ?string $regime, string $key): LeadTime
    {
        $periods = config('legal-consent.notice_periods');
        $periods = is_array($periods) ? $periods : [];

        // The two minima are combined with max(), not chosen between. A deemed-consent change
        // under P2B owes both the § 308 Nr. 5 benchmark and the Art. 3 standstill, and letting the
        // regime replace the mode would have cut a 60-day deemed window to 15 — a regression
        // dressed as a feature. An info-only change has no mode benchmark at all, which is why it
        // had no check whatsoever until its regime supplied one.
        $modeMinimum = match ($mode) {
            NoticeMode::DeemedConsent => $this->period($periods, 'deemed_consent_min_days'),
            NoticeMode::ActiveReconsent => $this->period($periods, 'active_reconsent_min_days'),
            default => 0,
        };

        $regimeKey = $regime === null ? null : (self::REGIME_PERIOD_KEYS[$regime] ?? null);
        $regimeMinimum = $regimeKey === null ? 0 : $this->period($periods, $regimeKey);

        // Clamp the config too, not just the override: a statutory period sits in the same
        // published array as the freely-tunable ones, so lowering it looks like an ordinary knob.
        // No input path may undercut a floor the law fixes.
        $floor = $regime === null ? 0 : (self::STATUTORY_FLOORS[$regime] ?? 0);
        $resolved = max($modeMinimum, $regimeMinimum, $floor);
        $months = $regime === null ? null : (self::STATUTORY_MONTHS[$regime] ?? null);

        // Which of the three set the number. The statute where it is as long as the others, because
        // it is the one rule no setting can talk down; then the regime's own setting where it is
        // longer than the mode's benchmark; then the benchmark.
        $basis = match (true) {
            $resolved === 0 => LeadTimeBasis::None,
            $floor > 0 && $floor >= $resolved => LeadTimeBasis::Statute,
            $regimeMinimum > $modeMinimum => LeadTimeBasis::RegimeSetting,
            default => LeadTimeBasis::ModeBenchmark,
        };

        $override = IntegerSetting::from($this->documents[$key]['min_lead_days'] ?? null);

        if ($override === null) {
            return new LeadTime($resolved, $basis === LeadTimeBasis::Statute ? $months : null, $basis, $regime);
        }

        // A statutory period may only be lengthened by an override. A regime without a legal floor
        // — and a change with no regime at all — may be tuned down, which is the point of the knob,
        // down to no period at all: below zero, a deemed-consent window could close before its own
        // announcement, and a configured period below zero already counts as zero.
        $days = $floor > 0 ? max($override, $resolved) : max(0, $override);

        if ($days === $resolved) {
            return new LeadTime($resolved, $basis === LeadTimeBasis::Statute ? $months : null, $basis, $regime);
        }

        return new LeadTime($days, null, $days === 0 ? LeadTimeBasis::None : LeadTimeBasis::DocumentSetting, $regime);
    }

    /**
     * Whether a notice delivered at $delivered left its recipient the objection period of a
     * deemed-consent version.
     *
     * § 308 Nr. 5 BGB lets silence bind only after a reasonable period to object, with the warning
     * given at the beginning of that period. Publishing checks the period from the announcement; a
     * recipient whose notice arrived later, behind a queue backlog or a retry, has less of it. So it
     * is measured again here from the day their notice was delivered, the way publishing measures it:
     * in days from the start of that day, and on the calendar as well for a regime the law counts in
     * months. A notice delivered after the deadline leaves no period at all.
     *
     * The days are the ones the version was published under. A version published before they were
     * stored is measured against the configuration, but never against more than the window it left
     * from its announcement: it was published under the configuration of its day, which may have
     * been shorter, and a notice delivered when it was announced was on time then.
     */
    public function leavesObjectionPeriod(LegalDocument $version, CarbonImmutable $delivered): bool
    {
        $deadline = $version->objection_deadline;

        if (! $deadline instanceof CarbonImmutable || $delivered->greaterThan($deadline)) {
            return false;
        }

        $start = $delivered->startOfDay();
        $minDays = $version->objection_min_days ?? $this->unstoredPeriod($version, $deadline);

        return ! $start->addDays($minDays)->greaterThan($deadline)
            && $this->calendarShortfall($version->regime, $start, $deadline) === null;
    }

    /**
     * The period to measure a version by that was published before its period was stored: the
     * configured one, capped at the whole days from the start of its announcement day to its deadline.
     */
    private function unstoredPeriod(LegalDocument $version, CarbonImmutable $deadline): int
    {
        $configured = $this->minLeadDays(NoticeMode::DeemedConsent, $version->regime, $version->key);
        $announced = $version->announce_from;
        $granted = $announced instanceof CarbonImmutable ? (int) floor($announced->startOfDay()->diffInDays($deadline, false)) : $configured;

        return min($configured, max(0, $granted));
    }

    /**
     * The days the calendar months of a regime ask for before $end, when $start leaves less than
     * them ({@see STATUTORY_MONTHS}), and null when it does not or the regime counts in days.
     *
     * The months run backward from the day of $end, and §§ 187, 188 BGB apply to such a period by
     * analogy: that day is not counted, and the period ends at the start of the day the same number
     * of months earlier. The latest day a notice may arrive is the day before, so for a change in
     * force on 1 September under § 675g Abs. 1 BGB it is 30 June, not 1 July. A month too short for
     * the day (31 August, two months back) ends the period at the start of that month's last day,
     * which leaves the reader the longer period. The days are what a refusal names: from the latest
     * day a notice may arrive to the day of $end.
     */
    private function calendarShortfall(?string $regime, CarbonImmutable $start, CarbonImmutable $end): ?int
    {
        $months = $regime === null ? null : (self::STATUTORY_MONTHS[$regime] ?? null);

        if ($months === null) {
            return null;
        }

        $periodStart = $end->startOfDay()->subMonthsNoOverflow($months);

        return $start->startOfDay()->greaterThanOrEqualTo($periodStart)
            ? (int) round($periodStart->subDay()->diffInDays($end->startOfDay()))
            : null;
    }

    /**
     * One `notice_periods` value, falling back to the material default when the published config
     * dropped or corrupted the key. A number from `env()` counts ({@see IntegerSetting}).
     *
     * @param  array<array-key, mixed>  $periods
     */
    private function period(array $periods, string $key): int
    {
        return IntegerSetting::from($periods[$key] ?? null) ?? self::MATERIAL_MIN_LEAD_DAYS;
    }

    /**
     * A deemed-consent change needs an objection window that closes before the change takes
     * effect, so the subject can actually object in time (§ 308 Nr. 5 lit. a BGB). Returns the
     * validated deadline so the caller can measure the statutory period against it.
     */
    private function assertObjectionWindow(?CarbonImmutable $objectionDeadline, CarbonImmutable $enforce, string $key): CarbonImmutable
    {
        if (! $objectionDeadline instanceof CarbonImmutable) {
            throw new LegalPublishRefused(
                "A deemed-consent change to '{$key}' needs an objection deadline (the Widerspruchsfrist) — silence past it is deemed acceptance (§ 308 Nr. 5 lit. a BGB)."
            );
        }

        if ($objectionDeadline->greaterThanOrEqualTo($enforce)) {
            throw LegalPublishRefused::because(
                PublishRefusal::ObjectionDeadlineNotBeforeEffectiveDate,
                "The objection deadline ({$objectionDeadline->toDateString()}) for '{$key}' must fall before the effective date ({$enforce->toDateString()}) — the subject must be able to object before the change takes effect.",
                ['deadline' => $objectionDeadline->toDateString(), 'enforce' => $enforce->toDateString()],
            );
        }

        return $objectionDeadline;
    }

    /**
     * A regime must be one of the known set. An unrecognized value (a typo like 'psd2_675') would
     * fail open: it falls through to the freely-tunable mode default instead of its statutory
     * period, so a payment change could ship with a two-week window where § 675g demands two
     * months. Fail loud instead.
     */
    private function assertRegimeKnown(?string $regime, string $key): void
    {
        if ($regime !== null && ! in_array($regime, self::REGIMES, true)) {
            throw new LegalPublishRefused(
                "Unknown regime '{$regime}' for '{$key}'. Use one of: ".implode(', ', self::REGIMES).'. An unrecognized regime would silently fall back to a tunable default instead of its statutory notice period.'
            );
        }
    }

    /**
     * A regime declared on a change that owes no notice.
     *
     * Naming a statutory regime says "this change is regulated"; publishing it as a silent
     * editorial change says "no notice is owed". Both cannot be true, and the combination is not
     * merely odd — the regime's advance period is then never applied to anything, which is exactly
     * the shape of the defect this whole area was reported for: a setting that reads as in force
     * and is inert.
     *
     * Deliberately narrow. Whether, say, a P2B change may be published as deemed consent rather
     * than info-push is a legal judgment per case, and a guard that decided it here would be
     * asserting law the package has no business asserting. This one needs no judgment: the mode
     * says there is nothing to announce.
     */
    private function assertRegimeCoherentWithMode(?string $regime, NoticeMode $mode, string $key): void
    {
        if ($regime !== null && ! $mode->requiresNotice()) {
            throw new LegalPublishRefused(
                "Regime '{$regime}' was declared on a silent editorial change to '{$key}'. An editorial change owes no notice, so the regime's advance-notice period would never be applied — publish it without a regime, or classify the change as the one it is (--info, --deemed or --active)."
            );
        }
    }

    /**
     * Refuse to publish a version in a locale the app does not declare in
     * `legal-consent.locales` — an unlisted locale is almost always a typo, and shipping a
     * document nobody's gate/banner ever looks for is a silent proof gap. The list is read
     * through {@see DocumentMatrix}, so an empty or missing one means the default locale alone,
     * as it does for the admin screens, the document route and every command.
     */
    private function assertLocaleSupported(string $locale): void
    {
        $supported = DocumentMatrix::locales();

        if (! in_array($locale, $supported, true)) {
            throw new LegalPublishRefused(
                "Locale '{$locale}' is not in the configured legal-consent.locales (".implode(', ', $supported).'). Add it there, or publish a supported locale.'
            );
        }
    }

    private function typeFor(string $key): DocumentType
    {
        $basis = $this->documents[$key]['legal_basis'] ?? 'contract';

        return DocumentType::fromLegalBasis(is_string($basis) ? $basis : 'contract');
    }

    private function sourceNameFor(string $key): string
    {
        $source = $this->documents[$key]['source'] ?? 'markdown';

        return is_string($source) ? $source : 'markdown';
    }
}
