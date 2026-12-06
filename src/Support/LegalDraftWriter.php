<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Support;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Pushery\LegalConsent\Content\ContentFormat;
use Pushery\LegalConsent\Content\RawDocument;
use Pushery\LegalConsent\Content\RenderPipeline;
use Pushery\LegalConsent\Enums\DraftOrigin;
use Pushery\LegalConsent\Enums\ReviewState;
use Pushery\LegalConsent\Events\LegalDraftDiscarded;
use Pushery\LegalConsent\Events\LegalDraftReviewed;
use Pushery\LegalConsent\Events\LegalDraftSaved;
use Pushery\LegalConsent\Exceptions\LegalDraftChanged;
use Pushery\LegalConsent\Exceptions\LegalDraftNotFound;
use Pushery\LegalConsent\Exceptions\LegalSourceDraftCannotBeDiscarded;
use Pushery\LegalConsent\Models\LegalDraft;

/**
 * The only thing that writes a draft's bytes — so one class owns the invariant that
 * `legal_drafts.body` is always RenderPipeline output.
 *
 * That invariant is the security boundary for the first `{!! !!}` sink a consumer will build on
 * this: text is sanitized on the way in, by the same pipeline whose output the ledger hashes.
 * A second sanitizer anywhere would mean two allowlists — the ledger hashing one form while the
 * page renders another.
 *
 * Exactly two writers of `source_hash`, and the third method's abstention is the deliberate part:
 *
 *  - save()             a human typed → review resets to Draft. `source_hash` is not touched, so
 *                       editing the source locale stales every translation by derivation, with
 *                       zero rows written — and editing a stale translation cannot un-stale it.
 *  - markReviewed()     the explicit human sign-off → stamps `source_hash` from the source row.
 *                       Reviewing is the act of confirming this text against the current source,
 *                       so it is the one place a human may assert freshness.
 *  - applyTranslation() the machine → records the source hash it translated from and stays Draft.
 *                       Fresh but unreviewed: proof that the two predicates are independent.
 *
 * There is no path from applyTranslation() to Reviewed. That is what makes "a machine draft can
 * never be published" structural rather than a matter of discipline.
 *
 * Not `final`: `find()` is a `protected` seam, so a subclass can return the stale read a concurrent
 * writer sees (null while the row exists) and drive the insert→unique-violation→converge path,
 * which a single connection cannot otherwise provoke.
 */
readonly class LegalDraftWriter
{
    public function __construct(private RenderPipeline $pipeline) {}

    /**
     * A human wrote this text. Sanitizes, resets the review, bumps the revision — and does nothing
     * at all when the normalized bytes are unchanged, so an idle save never stales a translation
     * or invalidates a cache.
     */
    public function save(string $key, string $locale, string $body, ?string $actor = null): LegalDraft
    {
        $normalized = $this->normalize($key, $locale, $body);
        $hash = $this->pipeline->hashOf($normalized);

        $draft = $this->find($key, $locale);

        if ($draft instanceof LegalDraft && $draft->content_hash === $hash) {
            return $draft; // byte-identical after normalization: not a change
        }

        $draft = $this->persist($key, $locale, [
            'body' => $normalized,
            'content_hash' => $hash,
            'review_state' => ReviewState::Draft->value,
            'origin' => DraftOrigin::Authored->value,
        ], $draft);

        event(new LegalDraftSaved($draft, $actor));

        return $draft;
    }

    /**
     * The explicit human sign-off on these exact bytes — the only writer of Reviewed, and the only
     * path to a publishable draft. Stamps the source hash: reviewing a translation is asserting it
     * says what the source says right now.
     *
     * `$shownRevision` is the {@see revisionOf()} of the draft the reviewer was shown. When it is
     * given, a draft written since then is not signed off: a translation that landed, or a second
     * editor's save, between reading and pressing the button would otherwise carry an approval
     * nobody gave it. Either way the sign-off only stamps the revision it read here, so a write
     * racing the stamp itself is refused as well.
     *
     * @throws LegalDraftNotFound when the locale has no draft
     * @throws LegalDraftChanged when the draft was written after it was shown, or during the stamp
     */
    public function markReviewed(string $key, string $locale, ?string $actor = null, ?string $shownRevision = null): LegalDraft
    {
        $set = LegalDraftSet::for($key);
        $draft = $set->draft($locale);

        if (! $draft instanceof LegalDraft) {
            throw LegalDraftNotFound::for($key, $locale);
        }

        if ($shownRevision !== null && self::revisionOf($draft) !== $shownRevision) {
            throw LegalDraftChanged::sinceShown($key, $locale);
        }

        $sourceHash = $draft->locale === $this->sourceLocale() ? null : $set->source()?->content_hash;

        $draft = $this->persist($key, $locale, [
            'review_state' => ReviewState::Reviewed->value,
            'source_hash' => $sourceHash,
        ], $draft, expectedRevision: $draft->revision);

        event(new LegalDraftReviewed($draft, $actor));

        return $draft;
    }

    /**
     * A machine produced this translation. Records which source text it was made from, and leaves
     * the draft unreviewed — fresh but unpublishable until a human signs it off.
     */
    public function applyTranslation(string $key, string $locale, string $body, string $translatedFromHash, ?string $actor = null): LegalDraft
    {
        $normalized = $this->normalize($key, $locale, $body);

        $draft = $this->persist($key, $locale, [
            'body' => $normalized,
            'content_hash' => $this->pipeline->hashOf($normalized),
            'source_hash' => $translatedFromHash,
            'review_state' => ReviewState::Draft->value,
            'origin' => DraftOrigin::Machine->value,
        ], $this->find($key, $locale));

        event(new LegalDraftSaved($draft, $actor));

        return $draft;
    }

    /**
     * Throw a draft away, so the locale is back to having no draft at all.
     *
     * The case it exists for is a machine translation nobody wants: it holds a language in a state
     * that is neither published nor gone, and for an informational page it holds that language out
     * of release entirely, because only locales with a publishable draft are released. Without a
     * door here a consuming application deletes the row itself, which puts a second writer on a
     * table this class exists to be the only writer of.
     *
     * The source locale is refused, and the check runs before the lookup. Every translation
     * measures its freshness against the source's hash and falls back to the source when it has
     * none of its own, so removing it would leave every other locale of that key measured against
     * a text that does not exist. Asking first means the answer is the structural one even when
     * there is no source row to find — "you may not" is the useful reply there, not "not found".
     *
     * Nothing about the ledger changes: this touches a draft, never a published version.
     */
    public function discard(string $key, string $locale, ?string $actor = null): void
    {
        if ($locale === $this->sourceLocale()) {
            throw LegalSourceDraftCannotBeDiscarded::for($key, $locale);
        }

        $draft = $this->find($key, $locale);

        if (! $draft instanceof LegalDraft) {
            throw LegalDraftNotFound::for($key, $locale);
        }

        $draft->delete();

        // Fired with the row already gone, carrying the last state it had — so a listener can say
        // what was discarded without a query that would find nothing.
        event(new LegalDraftDiscarded($draft, $actor));
    }

    /** Set the version the next release will carry. Kept on the source row; read for every locale. */
    public function setVersion(string $key, string $version): LegalDraft
    {
        $locale = $this->sourceLocale();
        $draft = $this->find($key, $locale);

        if (! $draft instanceof LegalDraft) {
            throw LegalDraftNotFound::for($key, $locale);
        }

        return $this->persist($key, $locale, ['version' => $version], $draft);
    }

    /**
     * Run the text through the one pipeline, so what is stored is exactly what a publish freezes.
     */
    private function normalize(string $key, string $locale, string $body): string
    {
        return $this->pipeline->process(new RawDocument(
            type: $key,
            locale: $locale,
            title: $key,
            body: $body,
            format: ContentFormat::Html,
            uiWording: 'n/a', // not stored on a draft; supplied only to satisfy the pipeline
        ))->html;
    }

    /**
     * Whether `$body` is the text `$draft` holds, after the normalization a save would store it with.
     *
     * A save of the same bytes is no change and keeps the sign-off, so a caller that reports what it
     * replaced asks this first rather than counting a save that wrote nothing.
     */
    public function sameText(string $key, string $locale, LegalDraft $draft, string $body): bool
    {
        return $this->pipeline->hashOf($this->normalize($key, $locale, $body)) === $draft->content_hash;
    }

    /**
     * A stored draft state: its row and its revision, the pair every write moves. '' for no draft.
     *
     * The row is part of it because a draft that was discarded and written again starts over at
     * revision 1, and the same number would then name a different text.
     */
    public static function revisionOf(?LegalDraft $draft): string
    {
        return $draft instanceof LegalDraft ? $draft->id.':'.$draft->revision : '';
    }

    protected function find(string $key, string $locale): ?LegalDraft
    {
        return LegalDraft::model()::query()->where('key', $key)->where('locale', $locale)->first();
    }

    /**
     * Insert or update, bumping `revision` with a single atomic statement rather than a
     * read-modify-write: `lockForUpdate()` compiles away on SQLite, so a read-then-increment
     * would silently race there while looking safe.
     *
     * `$expectedRevision` makes the update conditional on the row still being at that revision; a
     * row that moved in between is left alone and reported with {@see LegalDraftChanged}.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function persist(string $key, string $locale, array $attributes, ?LegalDraft $existing, ?int $expectedRevision = null): LegalDraft
    {
        if (! $existing instanceof LegalDraft) {
            try {
                // The INSERT runs inside its own transaction, and on PostgreSQL that is the whole
                // point rather than tidiness. A failed statement there aborts the entire open
                // transaction — every following query answers SQLSTATE 25P02, "current transaction
                // is aborted, commands ignored until end of transaction block" — so the recovery
                // read below is impossible unless the violation is confined to a savepoint. MySQL
                // and SQLite abort only the statement.
                //
                // Without the wrapper the recovery is reachable only at transaction level 0, and any
                // caller wrapping a save in DB::transaction() sits at level 1. Laravel turns a nested
                // transaction into a SAVEPOINT, so this costs one savepoint and nothing else.
                return DB::transaction(function () use ($key, $locale, $attributes): LegalDraft {
                    // Saved through the model so the tenant stamp (BelongsToTenant's creating hook) lands.
                    // The columns go in one by one through setAttribute(), which reads no guard, because
                    // nothing on the model is mass-assignable.
                    $draft = LegalDraft::resolve();
                    $columns = array_merge([
                        'key' => $key,
                        'locale' => $locale,
                        'body' => '',
                        'content_hash' => $this->pipeline->hashOf(''),
                        'revision' => 1,
                    ], $attributes);

                    foreach ($columns as $column => $value) {
                        $draft->setAttribute($column, $value);
                    }

                    $draft->save();

                    return $draft;
                });
            } catch (UniqueConstraintViolationException) {
                // A concurrent writer (a queued translation racing the editor's sync save) inserted
                // this (key, locale, tenant) between the caller's read and this insert. The unique
                // index — not a lost update — is the arbiter: re-read the row that won and converge
                // to the update path below, instead of surfacing the violation to the caller.
                $existing = LegalDraft::model()::query()->where('key', $key)->where('locale', $locale)->firstOrFail();
            }
        }

        // Through the model, so the class configured in `legal-consent.models` writes the change
        // and its observers hear it, while `revision + 1` stays one atomic statement.
        $written = $existing->advanceRevision($attributes, $expectedRevision);

        if ($expectedRevision !== null && ! $written) {
            throw LegalDraftChanged::sinceShown($key, $locale);
        }

        return $existing->refresh();
    }

    private function sourceLocale(): string
    {
        $locale = config('legal-consent.default_locale');

        return is_string($locale) ? $locale : 'de';
    }
}
