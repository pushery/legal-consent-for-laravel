<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Livewire;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Pushery\LegalConsent\Content\AcceptanceWording;
use Pushery\LegalConsent\Contracts\LegalTextTranslator;
use Pushery\LegalConsent\Contracts\NamesLegalTexts;
use Pushery\LegalConsent\Enums\BlockingReason;
use Pushery\LegalConsent\Enums\DocumentType;
use Pushery\LegalConsent\Enums\DraftRefusal;
use Pushery\LegalConsent\Enums\LeadTimeBasis;
use Pushery\LegalConsent\Enums\NoticeMode;
use Pushery\LegalConsent\Enums\ReviewState;
use Pushery\LegalConsent\Exceptions\LeadTimeTooShortException;
use Pushery\LegalConsent\Exceptions\LegalDocumentTooLarge;
use Pushery\LegalConsent\Exceptions\LegalDocumentUnparsable;
use Pushery\LegalConsent\Exceptions\LegalDraftChanged;
use Pushery\LegalConsent\Exceptions\LegalDraftNotFound;
use Pushery\LegalConsent\Exceptions\LegalPublishRefused;
use Pushery\LegalConsent\Exceptions\LegalReleaseNotReady;
use Pushery\LegalConsent\Exceptions\LegalSourceDraftCannotBeDiscarded;
use Pushery\LegalConsent\Exceptions\NoticeTimelineInvertedException;
use Pushery\LegalConsent\Exceptions\TranslationRefused;
use Pushery\LegalConsent\Exceptions\TranslatorNotConfigured;
use Pushery\LegalConsent\Jobs\TranslateLegalDraft;
use Pushery\LegalConsent\Livewire\Concerns\AnnouncesStatus;
use Pushery\LegalConsent\Livewire\Concerns\AuthorizesLegalAdmin;
use Pushery\LegalConsent\Livewire\Concerns\NamesChangedSentences;
use Pushery\LegalConsent\Livewire\Concerns\WordsPublishRefusals;
use Pushery\LegalConsent\Livewire\Concerns\WordsReleaseStatus;
use Pushery\LegalConsent\Models\LegalDocument;
use Pushery\LegalConsent\Models\LegalDraft;
use Pushery\LegalConsent\Support\CalendarDate;
use Pushery\LegalConsent\Support\DocumentMatrix;
use Pushery\LegalConsent\Support\DocumentTitle;
use Pushery\LegalConsent\Support\LeadTime;
use Pushery\LegalConsent\Support\LegalDocumentPublisher;
use Pushery\LegalConsent\Support\LegalDocumentReleaser;
use Pushery\LegalConsent\Support\LegalDraftSet;
use Pushery\LegalConsent\Support\LegalDraftWriter;
use Pushery\LegalConsent\Support\ReleaseOptions;
use Pushery\LegalConsent\Support\TenantContext;

/**
 * Edits one draft — one document key, one locale.
 *
 * The editor never writes bytes itself: every Save/Translate goes through {@see LegalDraftWriter},
 * which owns the invariant that a draft body is always sanitized pipeline output. That is what
 * keeps this screen — the app's first `{!! !!}` sink — from becoming a stored-XSS hole: the text
 * is sanitized on the way in, by the same allowlist the ledger hashes.
 *
 * Fail-closed behind {@see AuthorizesLegalAdmin} (404 with no ability configured).
 */
final class LegalTextEditor extends Component
{
    use AnnouncesStatus;
    use AuthorizesLegalAdmin;
    use NamesChangedSentences;
    use WordsPublishRefusals;
    use WordsReleaseStatus;

    /**
     * The draft identity this editor was opened on — one document key, one locale.
     *
     * Both are `#[Locked]`. They are set once at mount and never derived again, and together they
     * address the row that save(), translate() and markReviewed() write to. Left writable, the
     * browser picks that address at click time: markReviewed() is the human sign-off on these
     * bytes and the only route to a publishable draft, so a sign-off that can be redirected to a
     * draft the screen never rendered is not a sign-off. No view binds either of them — only
     * $body is bound.
     */
    #[Locked]
    public string $key = '';

    /** Locked for the reason above: it is half of the row identity, not an input. */
    #[Locked]
    public string $locale = '';

    /**
     * The objection window a deemed-consent release binds on: announce, deadline, enforce.
     *
     * This surface is here rather than on the manager grid. The deemed and info-only modes belong
     * to "the editor controls or the CLI, not a button on an overview grid", as `LegalTextManager`
     * puts it: a deemed release binds people by their silence (§ 308 Nr. 5 BGB), and a one-click
     * grid action is the wrong amount of friction for that.
     *
     * Empty strings rather than nulls because they are bound to date inputs, which submit "".
     *
     * For a contract the form opens on a window that already holds: announced today, the objection
     * deadline on the first day the publisher accepts for the regime, effective the day after
     * ({@see fillWindow()}). The later two follow the announcement and the regime until somebody
     * sets them by hand.
     */
    public string $announceAt = '';

    /** The date an objection must arrive by. See {@see $announceAt}. */
    public string $objectionDeadline = '';

    /** The date the change takes effect. See {@see $announceAt}. */
    public string $enforceAt = '';

    /** Whether the change grants a free right to terminate (§ 675g Abs. 2, P2B Art. 3). */
    public bool $offersTermination = false;

    /** Whether the unmodified version stays on offer to whoever objects. */
    public bool $keepsUnmodified = false;

    /**
     * Whether the dialog of "save and publish" is open. A view state bound to the modal; the
     * confirmation derives everything it releases itself, so a client that opens it changes nothing.
     */
    public bool $releaseDialog = false;

    /** The scope of the WireKit view's unsaved hint around the text, counted as saved by a save. */
    public const string UNSAVED_TEXT = 'legal-text';

    /** The scope of the unsaved hint around the release form, counted as saved by a release. */
    public const string UNSAVED_RELEASE = 'legal-release';

    /**
     * The mode the dialog releases in, a NoticeMode value. Chosen by the operator; confirmRelease()
     * takes only a mode the document's type allows, and the publisher refuses any other.
     */
    public string $releaseMode = '';

    /**
     * Whether somebody set the objection deadline by hand, so the window no longer moves it.
     *
     * Locked, because only the hook that hears the field writes it: a client that set it would only
     * stop its own form from following the announcement.
     */
    #[Locked]
    public bool $deadlineChosen = false;

    /** Whether somebody set the effective date by hand. Locked for the reason above. */
    #[Locked]
    public bool $enforceChosen = false;

    /**
     * Which legal regime the change is being made under — one of the publisher's own.
     *
     * The five fields above are scheduling; these two are the classification, and that is why they
     * are here rather than left out as two more inputs. `ReleaseOptions` calls itself "the
     * operator's legal classification of one change", and this screen built five of its seven
     * fields: a release from here therefore froze a contract change with no regime and no class,
     * and nothing said so — the publish succeeded and the columns were null.
     *
     * It matters most exactly where it is quietest. A deemed-consent release binds people by their
     * silence, and the classification is what that binding is later argued from.
     *
     * An empty string means the operator has not said yet. A release with an objection window
     * needs a regime, so the screen names it among the missing fields ({@see missingWindowFields()})
     * rather than passing on "not classified".
     */
    public string $regime = '';

    /**
     * The operator's own classification tag for this change — free text, as the CLI's is.
     *
     * Not a list, and deliberately: the publisher takes any string here and freezes it onto the
     * row, and its own option calls it a "legal-review classification tag (e.g.
     * agb_minor_peripheral, privacy_material)". A vocabulary invented on this screen would be a
     * second answer to a question the package has already left to the operator, and the two would
     * disagree the first time somebody used the command line.
     */
    public string $changeClass = '';

    /** The edited bytes. Client-writable by design — {@see LegalDraftWriter} sanitizes on the way in. */
    public string $body = '';

    /**
     * Bumped whenever the server replaces the body, so the view can key the rich editor off it.
     *
     * The WireKit editor lives behind `wire:ignore`, which is WireKit's documented integration and
     * keeps Livewire from morphing a mounted ProseMirror node. It also keeps a server-side
     * replacement out: after a translation the visible editor still showed the old text while the
     * hidden field already carried the new one, so the reader edited what they saw, the engine
     * wrote its own document back on the next keystroke, and a save stored the old text over the
     * translation. Nothing failed anywhere, which is why this is data loss rather than a display
     * fault.
     *
     * Not `md5($body)`, which is the obvious derivation and fires too often. The client's own
     * typing reaches the server with the next action, so a plain save would change that key too and
     * rebuild the editor from scratch — on a privacy notice of some fifteen kilobytes that throws
     * away the cursor and the scroll position of the text somebody is proofreading, every time they
     * save. The question the key has to answer is not "did the text change" but "did it change
     * without the client doing it", and only the server can know that.
     *
     * The same shape as `$statusNonce`, and locked where that one is not. The sibling is unlocked
     * because a client bumping it only re-announces a sentence the server already wrote; this one
     * decides whether the mounted editor is torn down and rebuilt, so a client that bumps it throws
     * away its own cursor and whatever the engine holds that the property does not. Nothing needs to
     * write it from the browser, and the stricter classification costs nothing.
     */
    #[Locked]
    public int $bodyNonce = 0;

    /**
     * Whether this page dispatched a translation whose result it has not taken yet.
     *
     * Locked, because it is not an input: a client that set it would have the next render replace
     * its unsaved edits with the stored draft.
     */
    #[Locked]
    public bool $awaitingTranslation = false;

    /**
     * The row and revision of the draft whose text this page holds, or '' when it holds none.
     *
     * This is how a page tells that a finished translation wrote something, and it needs evidence
     * of its own for that. A failure is read once, by whichever page polls first, and a marker that
     * ran out its hour leaves nothing behind at all, so a page that found neither announced a
     * machine translation over the text it already had. Every write moves the revision, a
     * translation that answered with the stored text included: a draft whose revision differs from
     * this one has been written since this page read or wrote it.
     *
     * Kept where the page and the stored draft meet: on mount, after the page's own save and
     * sign-off, and when it takes a translation. Locked for the reason {@see $awaitingTranslation}
     * is.
     */
    #[Locked]
    public string $heldRevision = '';

    /**
     * Whether the screen opens with its own page title. Same switch, same reason, as the overview
     * beside it: an admin frame that titles itself would otherwise show two.
     */
    #[Locked]
    public bool $heading = true;

    /**
     * The document key arrives as `documentKey`, never `key`: Livewire reserves `key` for its own
     * DOM-diffing identity and strips it before mount(), so `<livewire:… :key="'terms'" />` — the
     * form the docs used to show — could never reach this method. Mount it as
     * `<livewire:legal-consent.legal-text-editor :document-key="'terms'" :locale="'de'" />`.
     * The internal property stays `$key`; only the mount parameter had to move.
     */
    public function mount(string $documentKey, string $locale, bool $heading = true): void
    {
        // The same refusal the manager makes at the top of releaseAll(), and for the same reason.
        // These are mount parameters rather than action arguments, so Livewire does not rewrite
        // them between requests — but the documentation says to mount this component inside your
        // own admin routing, and a consumer filling them from a route parameter has made them
        // client input without being told they had.
        //
        // Unchecked, an unknown key reaches the source factory, which has nothing to resolve for
        // it and raises: a 500 on an admin screen for a request that is not a thing.
        abort_unless(in_array($documentKey, $this->documentKeys(), true), 404);

        // And the locale, the one whose failure nothing reports. releaseDeemed() releases the
        // locales from the configuration, never the one this screen is editing: an editor mounted
        // on `fr` with `locales => ['de']` would accept the text, report it reviewed, and then
        // publish `de` while telling the operator that »terms« was released.
        abort_unless(in_array($locale, $this->locales(), true), 404);

        $this->key = $documentKey;
        $this->locale = $locale;
        $this->heading = $heading;

        // A page opened on a translation that is already running takes its result when it lands,
        // the same as the page that started it. Waiting only where the translation started, a
        // second admin, or the same one after a reload, kept the text from before, and a save
        // wrote it back over the translation.
        //
        // The marker is read before the draft. A translation that lands between the two reads then
        // shows its text here and at worst is reported as not finished; read the other way round,
        // the old text would be on screen with nothing waiting for the new one.
        $this->awaitingTranslation = $this->translating();

        $draft = LegalDraftSet::for($documentKey)->draft($locale);
        $this->heldRevision = $this->revisionOf($draft);
        $this->replaceBody($draft instanceof LegalDraft ? $draft->body : '');

        // A contract opens its objection window on dates that already hold. A contract's terms under
        // German law are German standard terms, so the regime starts there and stays a choice.
        if ($this->documentType()->allowsDeemedConsent()) {
            $this->regime = 'bgb_agb';
            $this->announceAt = CarbonImmutable::today()->toDateString();
            $this->fillWindow();
        }
    }

    /** The announcement moved, so the dates nobody set by hand move with it. */
    public function updatedAnnounceAt(): void
    {
        $this->fillWindow();
    }

    /** The regime decides the minimum, so the dates nobody set by hand follow it. */
    public function updatedRegime(): void
    {
        $this->fillWindow();
    }

    /** A deadline set by hand stays, and the effective date follows it until it is set too. */
    public function updatedObjectionDeadline(): void
    {
        $this->deadlineChosen = true;
        $this->fillWindow();
    }

    /** An effective date set by hand stays. */
    public function updatedEnforceAt(): void
    {
        $this->enforceChosen = true;
    }

    public function save(): void
    {
        // A status message after a save — WCAG 4.1.3: an action that changes the record announces
        // its result. A refused save has said why already, and saveAndRelease() announces the dialog
        // it opens instead.
        if ($this->saveDraft()) {
            $this->setStatus(__('legal-consent::ui.admin_status_saved'));
        }
    }

    /**
     * Save the draft and open the dialog that shows what a release of it would do: the languages,
     * the version it becomes, the mode with its consequence, the dates and the regime. The release
     * itself waits for the confirmation in the dialog ({@see confirmRelease()}).
     *
     * For the standard update that is made again and again: saving, signing off each language and
     * releasing from the overview were three screens, and what the release would set in motion was
     * shown on none of them before the press.
     */
    public function saveAndRelease(): void
    {
        if (! $this->saveDraft()) {
            return;
        }

        $offered = array_map(static fn (NoticeMode $mode): string => $mode->value, $this->releaseModes());

        if (! in_array($this->releaseMode, $offered, true)) {
            $this->releaseMode = $offered[0] ?? '';
        }

        $this->releaseDialog = true;
        $this->setStatus(__('legal-consent::ui.admin_status_release_dialog_open'));
    }

    /**
     * Release in the mode the dialog shows, after signing this language off.
     *
     * The person who confirms is the reviewer of the text in front of them, so the sign-off is part
     * of the confirmation, for the revision this page holds. A change with an objection window goes
     * through releaseDeemed(), with the dates of its form; every other mode is released at once.
     */
    public function confirmRelease(): void
    {
        $mode = NoticeMode::tryFrom($this->releaseMode);

        if (! $mode instanceof NoticeMode || ! in_array($mode, $this->releaseModes(), true)) {
            $this->setStatus(__('legal-consent::ui.admin_status_mode_not_offered'));

            return;
        }

        if (! $this->signOff()) {
            return;
        }

        $this->releaseDialog = false;

        if ($mode === NoticeMode::DeemedConsent) {
            $this->releaseDeemed();

            return;
        }

        $this->releaseIn($mode);
    }

    /**
     * Save the draft through the writer, and say on the status line why it was refused.
     */
    private function saveDraft(): bool
    {
        try {
            $draft = app(LegalDraftWriter::class)->save($this->key, $this->locale, $this->body, $this->actor());
        } catch (LegalDocumentTooLarge|LegalDocumentUnparsable $e) {
            // Both refusals come from the render pipeline and both are the operator's input, so
            // they belong on the screen rather than in a 500. The unparsable one is the sharper
            // case: it means the HTML parser stopped part-way, and the alternative to refusing is
            // freezing a hash over the fragment.
            $this->setStatus($this->notSavedBecause($e));

            return false;
        }

        // This page's own write is not the translation it may be waiting on.
        $this->heldRevision = $this->revisionOf($draft);

        // The text is stored: the WireKit view's unsaved hint stops counting it, and leaving the page
        // asks nothing. Any other request sends the deferred text along without storing it, which is
        // why the view counts a save only by this event.
        $this->dispatch('wirekit:saved', scope: self::UNSAVED_TEXT);

        return true;
    }

    /**
     * Sign this language off for the revision the page holds, unless it is reviewed already. The
     * refusals are the ones markReviewed() words, on the status line.
     */
    private function signOff(): bool
    {
        $draft = LegalDraftSet::for($this->key)->draft($this->locale);

        if ($draft instanceof LegalDraft && $draft->review_state === ReviewState::Reviewed) {
            return true;
        }

        try {
            $draft = app(LegalDraftWriter::class)->markReviewed($this->key, $this->locale, $this->actor(), $this->heldRevision);
        } catch (LegalDraftNotFound) {
            $this->setStatus(__('legal-consent::ui.admin_status_no_draft_to_review'));

            return false;
        } catch (LegalDraftChanged) {
            $this->setStatus(__('legal-consent::ui.admin_status_changed_before_review'));

            return false;
        }

        $this->heldRevision = $this->revisionOf($draft);

        return true;
    }

    /**
     * Release every ready language at once in `$mode`, worded on the status line as the overview
     * words its release.
     */
    private function releaseIn(NoticeMode $mode): void
    {
        $sentencesBefore = app(LegalDocumentReleaser::class)->sentencesBefore($this->key);

        try {
            $released = app(LegalDocumentReleaser::class)->release(
                $this->key,
                $mode,
                LegalDraftSet::for($this->key)->releaseLocales($this->locales()),
            );
        } catch (LegalReleaseNotReady $e) {
            $names = app(NamesLegalTexts::class);

            $this->setStatus(__('legal-consent::ui.admin_status_release_blocked', [
                'key' => $names->document($this->key),
                'reasons' => implode('; ', array_map(
                    static fn (string $locale, BlockingReason $reason): string => $names->language($locale).' ('.__($reason->label()).')',
                    array_keys($e->blocking),
                    $e->blocking,
                )),
            ]));

            return;
        } catch (LegalPublishRefused $e) {
            $this->setStatus(__('legal-consent::ui.admin_status_release_blocked', [
                'key' => app(NamesLegalTexts::class)->document($this->key),
                'reasons' => $this->publishRefusalReason($e),
            ]));

            return;
        }

        // The choices of the release form went out with it.
        $this->dispatch('wirekit:saved', scope: self::UNSAVED_RELEASE);
        $this->setStatus($this->releasedStatus($this->key, $released).$this->sentenceChangeNotice(app(LegalDocumentReleaser::class)->sentenceChangedIn($sentencesBefore, $released)));
    }

    public function translate(): void
    {
        $sourceLocale = $this->sourceLocale();

        if ($this->locale === $sourceLocale) {
            $this->setStatus(__('legal-consent::ui.admin_status_source_not_translated'));

            return;
        }

        $source = LegalDraftSet::for($this->key)->draft($sourceLocale);

        if (! $source instanceof LegalDraft) {
            $this->setStatus(__('legal-consent::ui.admin_status_no_source'));

            return;
        }

        // Off the request, where an application asked for that. The translator is the application's
        // own binding and might answer in microseconds or in minutes, and an inline call that
        // outlasts the request ends it in a 500. Dispatching answers that without this package
        // guessing a timeout on somebody else's service.
        //
        // The marker is written here rather than in the job, and that ordering is the point: between
        // dispatch and the worker picking the job up there is a window, and a screen that polled
        // through it would see no marker and conclude the translation had already finished.
        if ($this->queuesTranslation()) {
            // A second press while this draft is being translated starts nothing. The views disable the
            // button while a translation runs, but a press inside the round trip never sees that, and
            // a translator that bills per call would be paid again for the same text. Still not a
            // lock (see the job): the page waits on the run that is already going, which is also how
            // a page that did not start it comes to take the result.
            if ($this->translating()) {
                $this->awaitingTranslation = true;
                $this->setStatus(__('legal-consent::ui.admin_status_translation_running'));

                return;
            }

            $tenant = app(TenantContext::class)->current();

            Cache::store(TranslateLegalDraft::markerStore())->put(TranslateLegalDraft::markerFor($this->key, $this->locale, $tenant), true, now()->addHour());

            // The guard travels with the identifier: a worker has nobody signed in, and the job signs
            // this user in again for the translator call, on the guard the identifier came from. The
            // tenant travels for the same reason: the worker reads and writes the drafts of the tenant
            // this page shows, not the shared ones.
            TranslateLegalDraft::dispatch($this->key, $this->locale, $sourceLocale, $this->actor(), auth()->getDefaultDriver(), $tenant);

            $this->awaitingTranslation = true;
            $this->setStatus(__('legal-consent::ui.admin_status_translation_queued'));

            return;
        }

        try {
            $translated = app(LegalTextTranslator::class)->translate($source->body, $sourceLocale, $this->locale);
        } catch (TranslatorNotConfigured|TranslationRefused $e) {
            $this->setStatus($this->notSavedBecause($e));

            return;
        }

        try {
            $draft = app(LegalDraftWriter::class)->applyTranslation($this->key, $this->locale, $translated, $source->content_hash, $this->actor());
        } catch (LegalDocumentTooLarge|LegalDocumentUnparsable $e) {
            // The translator's output travels the same pipeline and is not privileged — a service
            // that returns something the parser gives up on must not freeze a fragment either.
            $this->setStatus($this->notSavedBecause($e));

            return;
        }

        $this->replaceBody($draft->body);
        $this->setStatus(__('legal-consent::ui.admin_status_machine_translated'));
    }

    /**
     * One tick of the poll the views run while a queued translation of this draft is underway.
     *
     * While the marker stands the run is still going: there is no result to take and nothing on the
     * screen to change, so the tick answers without a render. That spares every tick the draft
     * read, the lookups for the view and the text traveling back in the response. The first tick
     * after the marker is gone renders, and render() takes the result as it does on any request.
     */
    public function pollTranslation(): void
    {
        if ($this->translating()) {
            $this->skipRender();
        }
    }

    /**
     * A refused text, in the words of this screen.
     *
     * The exception's message is an English sentence for a log, and it can name a class to bind or
     * quote the HTML parser. The status line is for the person who has to act on it, on the screen or
     * through a screen reader.
     */
    private function notSavedBecause(TranslatorNotConfigured|LegalDocumentTooLarge|LegalDocumentUnparsable|TranslationRefused $refusal): string
    {
        return (string) __('legal-consent::ui.admin_status_not_saved', [
            'reason' => (string) __(DraftRefusal::of($refusal)->label(), DraftRefusal::valuesOf($refusal)),
        ]);
    }

    /** Whether this application asked for the translation to leave the request. */
    private function queuesTranslation(): bool
    {
        return (bool) config('legal-consent.translation.queue', false);
    }

    /**
     * Whether a translation of this draft is running right now.
     *
     * Private, and the views read it as view data rather than calling it: a public method on a
     * Livewire component is an action a client can call, and this is a reader. The poll asks
     * through {@see pollTranslation()}, which reads it and changes nothing.
     *
     * It is a hint rather than a lock — see the job — and it answers false when the feature is off,
     * so a screen without a queue never polls.
     */
    private function translating(): bool
    {
        return $this->queuesTranslation()
            && Cache::store(TranslateLegalDraft::markerStore())->get(TranslateLegalDraft::markerFor($this->key, $this->locale, app(TenantContext::class)->current())) === true;
    }

    /**
     * Take the result of a queued translation once the worker has finished with it.
     *
     * A dispatched job is invisible to the page that dispatched it: it writes the draft and clears
     * the marker, and nothing tells this component. `$body` is a persisted property, so it kept the
     * pre-translation text — on the server, not only in the DOM — and the page went on showing it
     * after polling stopped. A save then wrote that text over the translation, which is the same
     * silent loss the inline path had, on the route this package recommends for a real translator.
     *
     * It replaces unsaved edits, and that is the existing contract rather than a new one: the
     * inline path has always overwritten `$body` with the translation, and the status says which
     * text is now on screen.
     *
     * Announced only when the draft was written. A job that gave up, a translator that threw or a
     * source that vanished, leaves a failure record rather than a translation, and claiming a
     * machine translation there would be a report about something that did not happen. The record
     * is read once, though, and a page that finds none still needs to know whether the run wrote:
     * {@see $heldRevision} answers that.
     *
     * `$translating` is the marker as render() read it, before the draft, for the reason mount()
     * gives for its own order: a translation that lands between the two reads is taken on the next
     * request. In the other order it would leave the old text beside a marker that is gone, which
     * reads as a run that wrote nothing.
     */
    private function takeQueuedTranslation(?LegalDraft $draft, bool $translating): void
    {
        if (! $this->awaitingTranslation || $translating) {
            return;
        }

        $this->awaitingTranslation = false;

        // A failure is read before the draft, because it is the more specific answer: a run that
        // recorded one left the draft exactly as it was, so the check below would end in silence
        // and the operator would be left to infer the failure from a text that never appeared.
        $failure = TranslateLegalDraft::takeFailure($this->key, $this->locale, app(TenantContext::class)->current());

        if ($failure !== null) {
            $this->setStatus($failure !== ''
                ? __('legal-consent::ui.admin_status_not_saved', ['reason' => $failure])
                : __('legal-consent::ui.admin_status_translation_failed'));

            return;
        }

        // Nothing written and no recorded failure means the run is over and left nothing: the marker
        // reached its time-to-live, a worker was replaced before it wrote, or another page open on
        // the same draft read the failure first. No draft at all, or the one this page already
        // holds. It is the last path that could end in silence, and silence here reads as the run
        // still being underway, which is exactly the hour this whole mechanism was built to stop.
        if (! $draft instanceof LegalDraft || $this->revisionOf($draft) === $this->heldRevision) {
            $this->setStatus(__('legal-consent::ui.admin_status_translation_failed'));

            return;
        }

        $this->heldRevision = $this->revisionOf($draft);

        // The bytes move only when they differ, because replacing them tears the editor down and
        // rebuilds it. The sentence is not conditional on that: a translator that answered with the
        // text already on screen still finished, and a screen left reading "queued" over a finished
        // run is the same defect one case over.
        if ($draft->body !== $this->body) {
            $this->replaceBody($draft->body);
        }

        $this->setStatus(__('legal-consent::ui.admin_status_machine_translated'));
    }

    /** A draft's row and revision, the pair every write moves; '' for no draft. */
    private function revisionOf(?LegalDraft $draft): string
    {
        return LegalDraftWriter::revisionOf($draft);
    }

    /**
     * The one writer of `$body` on the server, so the nonce cannot be forgotten at a new call site.
     *
     * {@see $bodyNonce} for why the view needs to know, and why the answer is not a hash of the
     * text. Livewire's own hydration writes the property directly, which is correct: that is the
     * client's text arriving, and the editor already holds it.
     */
    private function replaceBody(string $body): void
    {
        $this->body = $body;
        $this->bodyNonce++;
    }

    /**
     * Take a draft away, through the one writer that is allowed to.
     *
     * ## why this belongs on the screen and not in a consumer's frame
     *
     * `LegalDraftWriter::discard()` exists precisely so an application does not delete the row
     * itself — it refuses the source locale, fires `LegalDraftDiscarded` for a listener to record,
     * and is the only writer of that table. A screen that does not offer it sends every consumer
     * who wants the door to build the action beside it, which is how a second writer appears.
     *
     * A machine translation nobody wants is the case that needs it: it holds a language in a state
     * that is neither published nor gone, and for an informational page it holds that language out
     * of release entirely, because only locales with a publishable draft are released.
     *
     * ## the refusals answer in our words, not the writer's
     *
     * Both messages are written for whoever reads a stack trace — *"Discard a translation, or
     * rewrite the source with save()"* is advice to a developer. Neither can be reached from this
     * screen, because the control is only offered for a translation that has a draft; they are
     * caught because a Livewire action is client-callable and a screen must not answer a crafted
     * call with an error page.
     */
    public function discard(): void
    {
        // No authorization call of its own, and that is not an omission: {@see AuthorizesLegalAdmin}
        // checks in `boot()`, which runs on every request rather than only on mount — so an admin
        // whose access was revoked mid-session is stopped before any action of this class runs.
        try {
            app(LegalDraftWriter::class)->discard($this->key, $this->locale, $this->actor());
        } catch (LegalSourceDraftCannotBeDiscarded) {
            $this->setStatus(__('legal-consent::ui.admin_status_source_not_discarded'));

            return;
        } catch (LegalDraftNotFound) {
            $this->setStatus(__('legal-consent::ui.admin_status_no_draft_to_discard'));

            return;
        }

        // The component owns the text, so it clears it itself rather than leaving the screen showing
        // a draft that no longer exists. Through replaceBody(), which is what carries the change
        // into the rich editor behind `wire:ignore` — without it the field would still hold the old
        // bytes and the next save would write them straight back.
        $this->replaceBody('');
        // Nothing of the discarded text is unsaved any more.
        $this->dispatch('wirekit:saved', scope: self::UNSAVED_TEXT);
        $this->setStatus(__('legal-consent::ui.admin_status_draft_discarded'));
    }

    public function markReviewed(): void
    {
        // The control is only offered for a locale that has a draft; the catch is there because a
        // Livewire action is client-callable, and a screen answers a call it cannot serve with a
        // status line, never an error page, as discard() does.
        //
        // The sign-off is for the draft this page holds, named by its revision: a translation that
        // landed, or a second editor's save, since this page read the draft would otherwise become
        // publishable under this reviewer's name without anyone having read it.
        try {
            $draft = app(LegalDraftWriter::class)->markReviewed($this->key, $this->locale, $this->actor(), $this->heldRevision);
        } catch (LegalDraftNotFound) {
            $this->setStatus(__('legal-consent::ui.admin_status_no_draft_to_review'));

            return;
        } catch (LegalDraftChanged) {
            $this->setStatus(__('legal-consent::ui.admin_status_changed_before_review'));

            return;
        }

        // The sign-off writes the row as well, and it is not the translation either.
        $this->heldRevision = $this->revisionOf($draft);
        $this->setStatus(__('legal-consent::ui.admin_status_reviewed'));
    }

    /**
     * Publish this language where it has never been published while another language of the same
     * text holds a version in force: the same version, in the mode that version went out in.
     *
     * It changes nothing about the contract and only adds the language. A consent is held across
     * languages (ConsentGate::holds()), so whoever accepted the version in another language holds it
     * in this one as well, and a re-consent version owes its notice only to those who hold an older
     * major. "Release all" would release every reviewed language as a new version instead.
     *
     * Offered only where that holds ({@see versionToTranslate()}); anywhere else this is refused with
     * a sentence and the language goes out with the next change.
     */
    public function publishTranslation(): void
    {
        $active = $this->versionToTranslate();

        if (! $active instanceof LegalDocument || ! $active->notice_mode instanceof NoticeMode) {
            $this->setStatus(__('legal-consent::ui.admin_status_translation_not_offered'));

            return;
        }

        try {
            app(LegalDocumentReleaser::class)->release($this->key, $active->notice_mode, [$this->locale]);
        } catch (LegalReleaseNotReady $e) {
            $names = app(NamesLegalTexts::class);

            $this->setStatus(__('legal-consent::ui.admin_status_release_blocked', [
                'key' => $names->document($this->key),
                'reasons' => implode('; ', array_map(
                    static fn (string $locale, BlockingReason $reason): string => $names->language($locale).' ('.__($reason->label()).')',
                    array_keys($e->blocking),
                    $e->blocking,
                )),
            ]));

            return;
        } catch (LegalPublishRefused $e) {
            $this->setStatus(__('legal-consent::ui.admin_status_release_blocked', [
                'key' => app(NamesLegalTexts::class)->document($this->key),
                'reasons' => $this->publishRefusalReason($e),
            ]));

            return;
        }

        $this->setStatus(__('legal-consent::ui.admin_status_translation_published', [
            'language' => app(NamesLegalTexts::class)->language($this->locale),
            'version' => $active->version,
        ]));
    }

    /**
     * Publish a text that has never been published, at once and in the mode of its type.
     *
     * A first version has nothing anybody could object to, so no objection window and no lead time
     * apply to it: a contract asks for its first acceptance, a privacy notice is announced, an
     * informational page goes out silently. The overview's "release all" does the same, and the
     * editor used to offer only the objection window, which demanded a period for a text nobody
     * had seen yet.
     *
     * A text that has been published before is refused here with a sentence: its change is a legal
     * call the release form beneath makes, not this button.
     */
    public function publishFirst(): void
    {
        if ($this->hasPublishedVersion()) {
            $this->setStatus(__('legal-consent::ui.admin_status_already_published'));

            return;
        }

        $this->releaseIn($this->documentType()->materialChangeMode());
    }

    /**
     * Release this document across its locales as a deemed-consent change, on a stated objection
     * window.
     *
     * Every failure here is a status message, never a fatal. Five kinds can happen and they mean
     * different things to the person clicking:
     *
     *  - a date or the regime is empty, or a date cannot be read — {@see missingWindowFields()},
     *    {@see unreadableDates()}, each field named by its label
     *  - the set is not ready (a locale unwritten or unreviewed) — {@see LegalReleaseNotReady}
     *  - the window runs backwards — {@see NoticeTimelineInvertedException}
     *  - the window is shorter than the statutory lead time — {@see LeadTimeTooShortException}
     *  - the publisher refuses the version itself: a major that must gate, an objection deadline
     *    on or after the effective date, a version lower than the active one — {@see LegalPublishRefused}
     *
     * The last two are the ones that make this surface worth shipping rather than leaving to the
     * CLI: an operator picking dates in a form finds out immediately, in their own language, that
     * a window is too short to bind. A `php artisan` invocation tells them the same thing in a
     * stack trace, on a screen the person deciding is usually not looking at.
     */
    public function releaseDeemed(): void
    {
        $missing = $this->missingWindowFields();

        if ($missing !== []) {
            $this->setStatus(__('legal-consent::ui.admin_status_deemed_window_incomplete', [
                'fields' => implode(', ', $missing),
            ]));

            return;
        }

        $unreadable = $this->unreadableDates();

        if ($unreadable !== []) {
            $this->setStatus(__('legal-consent::ui.admin_status_deemed_dates_unreadable', [
                'fields' => implode(', ', $unreadable),
            ]));

            return;
        }

        $sentencesBefore = app(LegalDocumentReleaser::class)->sentencesBefore($this->key);

        try {
            $released = app(LegalDocumentReleaser::class)->release(
                $this->key,
                NoticeMode::DeemedConsent,
                // The locales a release of this document covers, which is not always every
                // configured one. This screen used to narrow nothing at all, so an
                // informational page released from here was refused over a language that binds
                // nobody — while the same page released from the grid went through.
                LegalDraftSet::for($this->key)->releaseLocales($this->locales()),
                new ReleaseOptions(
                    // An unsaid change class is null rather than "". The publisher freezes any
                    // string it is given, and an empty one would read as a class somebody chose.
                    changeClass: $this->changeClass === '' ? null : $this->changeClass,
                    // The regime and the three dates are present and readable by this point
                    // (missingWindowFields(), unreadableDates()), so they go through as they are.
                    regime: $this->regime,
                    announceAt: CalendarDate::parse($this->announceAt),
                    enforceAt: CalendarDate::parse($this->enforceAt),
                    objectionDeadline: CalendarDate::parse($this->objectionDeadline),
                    offersTermination: $this->offersTermination,
                    keepsUnmodified: $this->keepsUnmodified,
                ),
            );
        } catch (LegalReleaseNotReady $e) {
            $names = app(NamesLegalTexts::class);

            $this->setStatus(__('legal-consent::ui.admin_status_release_blocked', [
                'key' => $names->document($this->key),
                'reasons' => implode('; ', array_map(
                    // Named rather than keyed, on both halves of the sentence: the reasons have been
                    // translated since 0.22.0, and an administrator read `terms (fr)` beside them.
                    static fn (string $locale, BlockingReason $reason): string => $names->language($locale).' ('.__($reason->label()).')',
                    array_keys($e->blocking),
                    $e->blocking,
                )),
            ]));

            return;
        } catch (LeadTimeTooShortException $e) {
            // Worded in the screen's own language from the values the refusal carries. The minimum
            // and both dates are what an operator needs to fix it, so they stay in the sentence.
            $this->setStatus(__('legal-consent::ui.admin_status_deemed_window_rejected', [
                'reason' => __($e->label(), $this->namedByTheScreen($e->replacements())),
            ]));

            return;
        } catch (NoticeTimelineInvertedException $e) {
            // The same form, and it used to be missing here: the refusal's English sentence went
            // into the status line whole, so a German screen showed an English sentence inside a
            // German one.
            $this->setStatus(__('legal-consent::ui.admin_status_deemed_window_rejected', [
                'reason' => __($e->label(), $this->namedByTheScreen($e->replacements())),
            ]));

            return;
        } catch (LegalPublishRefused $e) {
            // Every other refusal the publisher makes: a major that must gate, an objection deadline
            // on the effective date, a version lower than the active one. It names the version and
            // what to publish instead, worded in this screen's language where it carries its reason.
            $this->setStatus(__('legal-consent::ui.admin_status_release_blocked', [
                'key' => app(NamesLegalTexts::class)->document($this->key),
                'reasons' => $this->publishRefusalReason($e),
            ]));

            return;
        }

        // The choices of the release form went out with it.
        $this->dispatch('wirekit:saved', scope: self::UNSAVED_RELEASE);
        $this->setStatus($this->releasedStatus($this->key, $released).$this->sentenceChangeNotice(app(LegalDocumentReleaser::class)->sentenceChangedIn($sentencesBefore, $released)));
    }

    public function render(): View
    {
        // Once per request, and before the draft: takeQueuedTranslation() says why the order matters.
        $translating = $this->translating();
        $set = LegalDraftSet::for($this->key);
        $draft = $set->draft($this->locale);

        $this->takeQueuedTranslation($draft, $translating);

        // Which sentence, decided here rather than in each view. The judgment has two reasons (the
        // source moved under a reviewed translation, or nobody ever confirmed this one), and two
        // views branching on their own would come to say different things about the same draft.
        $stale = $draft instanceof LegalDraft && $set->isStale($draft);
        $staleNotice = null;

        if ($stale) {
            $staleNotice = $set->wasConfirmedAgainstASource($draft)
                ? 'legal-consent::ui.admin_stale'
                : 'legal-consent::ui.admin_stale_unconfirmed';
        }

        return view('legal-consent::livewire.legal-text-editor', [
            'translating' => $translating,
            'sourceLocale' => $this->sourceLocale(),
            // A name rather than the code, so the button does not say "Translate from de" on a
            // German screen. The binding is what an application's own switcher already answers
            // with; the shipped one returns the code, so nothing moves for a consumer who has not
            // bound one.
            'sourceLanguage' => app(NamesLegalTexts::class)->language($this->sourceLocale()),
            // Names for the screen's own title too, which would otherwise read `terms — de`, like
            // the overview's row header.
            'documentName' => app(NamesLegalTexts::class)->document($this->key),
            'languageName' => app(NamesLegalTexts::class)->language($this->locale),
            'isSource' => $this->locale === $this->sourceLocale(),
            'reviewState' => $draft?->review_state->value,
            'stale' => $stale,
            'staleNotice' => $staleNotice,
            // The preview renders exactly what a publish would freeze — the already-sanitized body,
            // not a re-render — so it is a true fixpoint of what the subject will see.
            'preview' => $draft instanceof LegalDraft ? $draft->body : '',
            // Whether a release with an objection window can apply to this document at all. Only a
            // contract's terms can bind by silence, and the publisher refuses the mode for every other
            // type, so the block could only fail there. It was offered wherever a document asks
            // anything, which left it on a privacy notice and a consent as well.
            'offersDeemedRelease' => $this->documentType()->allowsDeemedConsent(),
            // A text never published is published at once, in the mode of its type, and the
            // objection window is not offered for it (publishFirst()).
            'firstPublication' => ! $this->hasPublishedVersion(),
            // The version this language can be added under without changing the contract, or null.
            'translationVersion' => $this->versionToTranslate()?->version,
            // The modes "save and publish" offers, the type's own first, and what the open dialog
            // shows a release in the chosen one would do.
            'releaseModes' => array_map(static fn (NoticeMode $mode): string => $mode->value, $this->releaseModes()),
            'releaseSummary' => $this->releaseDialog ? $this->releaseSummary() : null,
            'firstPublicationMode' => $this->documentType()->materialChangeMode()->value,
            // The first day each date can take, and the sentence that says why. The publisher
            // refuses the same window, so these hold the form to it before the press, and the
            // refusal stays the last line.
            'window' => $this->documentType()->allowsDeemedConsent() ? $this->windowLimits() : null,
        ]);
    }

    /**
     * Fill the dates of the window that nobody set by hand: the objection deadline on the first day
     * the publisher accepts for the announcement and the regime, the effective date the day after
     * it. A date that cannot be read leaves the others as they are.
     */
    private function fillWindow(): void
    {
        $announce = CalendarDate::parse($this->announceAt);

        if (! $announce instanceof CarbonImmutable) {
            return;
        }

        if (! $this->deadlineChosen) {
            $this->objectionDeadline = app(LegalDocumentPublisher::class)
                ->earliestObjectionDeadline($this->key, $this->knownRegime(), $announce)
                ->toDateString();
        }

        $deadline = CalendarDate::parse($this->objectionDeadline);

        if (! $this->enforceChosen && $deadline instanceof CarbonImmutable) {
            $this->enforceAt = $deadline->addDay()->toDateString();
        }
    }

    /**
     * The first day each date of the window can take, and the sentence that names the minimum.
     *
     * @return array{announce: string, deadline: string, enforce: string, lead: string}
     */
    private function windowLimits(): array
    {
        $publisher = app(LegalDocumentPublisher::class);
        $today = CarbonImmutable::today();
        $announce = CalendarDate::parse($this->announceAt);
        $from = $announce instanceof CarbonImmutable && $announce->greaterThan($today) ? $announce : $today;
        $deadline = $publisher->earliestObjectionDeadline($this->key, $this->knownRegime(), $from);
        $chosen = CalendarDate::parse($this->objectionDeadline);
        $effective = $chosen instanceof CarbonImmutable && $chosen->greaterThan($deadline) ? $chosen : $deadline;

        return [
            'announce' => $today->toDateString(),
            'deadline' => $deadline->toDateString(),
            'enforce' => $effective->addDay()->toDateString(),
            'lead' => $this->leadSentence($publisher->deemedLeadTime($this->key, $this->knownRegime())),
        ];
    }

    /**
     * The minimum in words, with the rule that sets it: the benchmark of § 308 Nr. 5 BGB, the
     * statute of the regime, or the setting the number comes from.
     */
    private function leadSentence(LeadTime $lead): string
    {
        if ($lead->days === 0) {
            return (string) __('legal-consent::ui.admin_deemed_lead_none');
        }

        if ($lead->basis === LeadTimeBasis::Statute) {
            $source = (string) __('legal-consent::ui.admin_deemed_lead_sources.'.$lead->regime);

            return $lead->months !== null
                ? trans_choice('legal-consent::ui.admin_deemed_lead_statute_months', $lead->months, ['days' => $lead->days, 'source' => $source])
                : trans_choice('legal-consent::ui.admin_deemed_lead_statute', $lead->days, ['source' => $source]);
        }

        return match ($lead->basis) {
            LeadTimeBasis::RegimeSetting => trans_choice('legal-consent::ui.admin_deemed_lead_regime_setting', $lead->days),
            LeadTimeBasis::DocumentSetting => trans_choice('legal-consent::ui.admin_deemed_lead_document', $lead->days),
            default => trans_choice('legal-consent::ui.admin_deemed_lead_mode', $lead->days),
        };
    }

    /** The regime the form holds, or null where it holds none the publisher knows. */
    private function knownRegime(): ?string
    {
        return in_array($this->regime, LegalDocumentPublisher::REGIMES, true) ? $this->regime : null;
    }

    /**
     * The version this language can be published under silently, or null where it cannot: it has
     * been published before, no other language holds a version in force, that version went out with
     * an objection window or as an announcement every party is owed, or the source has moved on to
     * another version, so a release would no longer carry the one the other languages hold.
     */
    private function versionToTranslate(): ?LegalDocument
    {
        if (LegalDocument::model()::query()->where('key', $this->key)->where('locale', $this->locale)->exists()) {
            return null;
        }

        $active = LegalDocument::model()::query()
            ->where('key', $this->key)
            ->where('is_active', true)
            ->orderByDesc('major_version')
            ->orderByDesc('minor_version')
            ->orderByDesc('patch_version')
            ->first();

        if (! $active instanceof LegalDocument
            || ! in_array($active->notice_mode, [NoticeMode::ActiveReconsent, NoticeMode::SilentEditorial], true)
            || ($active->enforce_from instanceof CarbonImmutable && $active->enforce_from->greaterThan(CarbonImmutable::now()))
            || LegalDraftSet::for($this->key)->version() !== $active->version) {
            return null;
        }

        return $active;
    }

    /**
     * The modes a release of this document can take, the mode of its type first: a first version
     * only in that mode, an informational page only silently, a deemed consent only for a contract,
     * and an active re-consent for anything but a privacy notice, as the publisher allows them.
     *
     * @return list<NoticeMode>
     */
    private function releaseModes(): array
    {
        $type = $this->documentType();
        $material = $type->materialChangeMode();

        if (! $this->hasPublishedVersion()) {
            return [$material];
        }

        // From the mode that asks the most of a reader to the one that asks nothing.
        $order = [NoticeMode::ActiveReconsent, NoticeMode::DeemedConsent, NoticeMode::InfoPush, NoticeMode::SilentEditorial];

        $modes = array_values(array_filter($order, static fn (NoticeMode $mode): bool => match (true) {
            ! $type->isConsentBearing() => $mode === NoticeMode::SilentEditorial,
            $mode === NoticeMode::DeemedConsent => $type->allowsDeemedConsent(),
            $mode === NoticeMode::ActiveReconsent => $type !== DocumentType::PrivacyNotice,
            default => true,
        }));

        // The mode of the type first, the one the overview releases in; the rest keep their order.
        usort($modes, static fn (NoticeMode $a, NoticeMode $b): int => ($b === $material) <=> ($a === $material));

        return $modes;
    }

    /**
     * What a release in the dialog's mode would do, for the dialog to show before the confirmation:
     * the languages it takes, those it leaves out and why, the version, the consequence of the mode,
     * the dates and the regime. The languages count this one as signed off, as the confirmation
     * signs it off.
     *
     * The heading and the acceptance sentence are the ones this language's version would freeze, and a
     * sentence asked for only because the document has none of its own says so.
     *
     * The dates come as markup, so that each one stays on one line ({@see windowInWords()}).
     *
     * @return array{languages: list<string>, left_out: list<string>, version: string, mode: string, dates: HtmlString, regime: ?string, heading: string, sentence: ?string, generic: bool}
     */
    private function releaseSummary(): array
    {
        $mode = NoticeMode::tryFrom($this->releaseMode) ?? ($this->releaseModes()[0] ?? $this->documentType()->materialChangeMode());
        $names = app(NamesLegalTexts::class);
        $set = LegalDraftSet::for($this->key);
        $configured = $this->locales();
        $ready = $set->releaseLocales($configured);

        if ($set->draft($this->locale) instanceof LegalDraft) {
            $ready[] = $this->locale;
        }

        $included = array_values(array_filter($configured, static fn (string $locale): bool => in_array($locale, $ready, true)));
        $blocking = $set->blockingLocales(array_values(array_diff($configured, $included)));
        $sentence = $this->documentType()->isConsentBearing() ? AcceptanceWording::for($this->key, $this->locale) : null;

        return [
            'languages' => array_map($names->language(...), $included),
            'left_out' => array_map(
                static fn (string $locale, BlockingReason $reason): string => $names->language($locale).' ('.__($reason->label()).')',
                array_keys($blocking),
                array_values($blocking),
            ),
            'version' => $this->releaseVersion($mode),
            'mode' => (string) __('legal-consent::ui.admin_release_modes.'.$mode->value.'.consequence'),
            'dates' => $mode === NoticeMode::DeemedConsent
                ? $this->windowInWords()
                : new HtmlString(e((string) __('legal-consent::ui.admin_release_dialog_now'))),
            'regime' => $mode === NoticeMode::DeemedConsent && $this->knownRegime() !== null
                ? (string) __('legal-consent::ui.admin_regimes.'.$this->knownRegime().'.name')
                : null,
            'heading' => DocumentTitle::for($this->key, $this->locale),
            'sentence' => $sentence,
            'generic' => AcceptanceWording::isGeneric($this->key, $this->locale, $sentence),
        ];
    }

    /**
     * The window of a release with an objection window in a sentence of the screen's language: each
     * date as a reader of that language writes it, the way the notices write it, and kept on one line,
     * so that a date never breaks at a hyphen or between its day and its month.
     *
     * The sentence and the dates are escaped before the three elements go in, so those are the only
     * markup in it. The placeholders are filled here rather than by the translator, which would put the
     * elements into the sentence before it is escaped.
     */
    private function windowInWords(): HtmlString
    {
        return new HtmlString(strtr(e((string) __('legal-consent::ui.admin_release_dialog_window')), [
            ':announce' => $this->dateInWords($this->announceAt),
            ':deadline' => $this->dateInWords($this->objectionDeadline),
            ':enforce' => $this->dateInWords($this->enforceAt),
        ]));
    }

    /**
     * One date of the window as the reader of this screen writes it, in an element that keeps it on one
     * line. A value this screen cannot read stays as it was typed: the release refuses it by name.
     */
    private function dateInWords(string $value): string
    {
        $date = CalendarDate::parse($value);

        return '<span style="white-space: nowrap">'.e($date instanceof CarbonImmutable ? CalendarDate::readable($date, app()->getLocale()) : $value).'</span>';
    }

    /**
     * The version a release in `$mode` would carry: the one stamped on the source while nothing has
     * been published under it, otherwise the next one the releaser derives for the mode.
     */
    private function releaseVersion(NoticeMode $mode): string
    {
        $stamped = LegalDraftSet::for($this->key)->version();

        if (is_string($stamped) && $stamped !== '' && ! LegalDocument::model()::query()->where('key', $this->key)->where('version', $stamped)->exists()) {
            return $stamped;
        }

        return app(LegalDocumentReleaser::class)->nextVersionFor($this->key, $mode);
    }

    /** Whether any version of this document has been published, in any language, for this tenant. */
    private function hasPublishedVersion(): bool
    {
        return LegalDocument::model()::query()->where('key', $this->key)->exists();
    }

    /** The document type this key is registered under, from the documents registry. */
    private function documentType(): DocumentType
    {
        return DocumentType::fromLegalBasis(DocumentMatrix::legalBasis($this->key));
    }

    /**
     * A refusal's placeholders, with the document named the way the rest of this screen names it.
     *
     * The refusals name the document by its package title, because they are also read where no
     * screen is. On a screen that is the one place the name differs: an application that binds
     * {@see NamesLegalTexts} so a document reads the same everywhere saw every other line say its
     * own name and the refusal say the package's.
     *
     * @param  array<string, int|string>  $replacements
     * @return array<string, int|string>
     */
    private function namedByTheScreen(array $replacements): array
    {
        $replacements['document'] = app(NamesLegalTexts::class)->document($this->key);

        return $replacements;
    }

    /**
     * The three dates of the window, each under the label the form shows for it.
     *
     * Keyed by the label's translation key, so a refusal names a field in the words the operator
     * is looking at rather than in this class's property names.
     *
     * @return array<string, string>
     */
    private function windowDates(): array
    {
        return [
            'legal-consent::ui.admin_deemed_announce' => $this->announceAt,
            'legal-consent::ui.admin_deemed_deadline' => $this->objectionDeadline,
            'legal-consent::ui.admin_deemed_enforce' => $this->enforceAt,
        ];
    }

    /**
     * The fields a release with an objection window was asked for without, by their labels.
     *
     * All three dates and the regime are required here, and the reason is the mode. A deemed
     * release binds people by their silence, and the window is the statement that binding rests
     * on. Left empty, the announcement would default to the moment of the click, and a change
     * released without a regime would be held against the tunable default alone: a configuration or
     * a per-document override that shortens it would apply, where the regime holds the statutory
     * floor (two months for a payment contract under § 675g BGB). Both are windows nobody chose.
     * The publisher refuses a missing objection deadline, one field at a time and in its own English
     * sentence; this names every empty field at once, in the reader's language.
     *
     * The change class and the two switches stay optional: they describe the change, and an
     * operator who leaves them unset has not left a date to a default.
     *
     * @return list<string>
     */
    private function missingWindowFields(): array
    {
        $fields = [...$this->windowDates(), 'legal-consent::ui.admin_deemed_regime' => $this->regime];

        return array_map(
            static fn (string $label): string => (string) __($label),
            array_keys(array_filter($fields, static fn (string $value): bool => $value === '')),
        );
    }

    /**
     * The date fields carrying something this screen cannot read, by their labels.
     *
     * Returned rather than thrown: the caller turns them into a status line, so an operator who
     * mistyped a date sees which field, not a 500, and not a silently dropped value that releases
     * with no deadline at all. The fields are named as the form labels them, not in English inside
     * a translated sentence.
     *
     * @return list<string>
     */
    private function unreadableDates(): array
    {
        $unreadable = [];

        foreach ($this->windowDates() as $label => $value) {
            if ($value !== '' && ! CalendarDate::parse($value) instanceof CarbonImmutable) {
                $unreadable[] = (string) __($label);
            }
        }

        return $unreadable;
    }

    /**
     * The document keys this instance has, as the manager derives them.
     *
     * @return list<string>
     */
    private function documentKeys(): array
    {
        // Through the matrix, not off the raw config: a registry with two readers has two answers,
        // and read raw, a list config such as `['terms', 'privacy']` would reach the screen as
        // documents named `0` and `1` while every command skips them.
        return DocumentMatrix::keys();
    }

    /**
     * The locales a release covers, read through {@see DocumentMatrix} like everywhere else, so
     * the two admin surfaces and the commands cannot disagree about which set a release touches.
     *
     * @return list<string>
     */
    private function locales(): array
    {
        return DocumentMatrix::locales();
    }

    private function sourceLocale(): string
    {
        $locale = config('legal-consent.default_locale');

        return is_string($locale) ? $locale : 'de';
    }

    /** The acting user's identifier, handed to the writer's events for the consumer's audit log. */
    private function actor(): ?string
    {
        $id = auth()->user()?->getAuthIdentifier();

        return is_int($id) || is_string($id) ? (string) $id : null;
    }
}
