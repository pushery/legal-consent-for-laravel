{{-- Polls only while a queued translation is running, and only where one can run at all: the
     component answers false when `translation.queue` is off, so an application without a queue never
     polls. A dispatched job is invisible to the page that dispatched it, and without this the
     operator would click Translate, read that it is running, and have to guess when to reload.

     `?? false` because this view can also be rendered standalone, with no Livewire component
     behind it. The flag is then absent, and absent means "do not poll", which is the only thing a
     render without a component can honestly mean; calling `$this->translating()` here would throw.

     Each tick calls `pollTranslation`, which answers without a render while the run is still going.
     The tick after it ends renders, takes the result, and stops the poll. --}}
<div @if ($translating ?? false) wire:poll.3s="pollTranslation" @endif>
    {{-- Left out where the embedding page titles itself (`:heading="false"`), the same switch the
         consent panel carries. The landmark then takes its name directly rather than pointing at a
         heading that is no longer in the document: `aria-labelledby` at a missing id names nothing,
         and an unnamed region is not an improvement on a duplicated title.
         `?? true` for a render outside the component, which passes no such flag. --}}
    <section @if ($heading ?? true) aria-labelledby="legal-text-editor-heading" @else aria-label="{{ ($documentName ?? $key).' — '.($languageName ?? $locale) }}" @endif>
        @if ($heading ?? true)
            <h1 id="legal-text-editor-heading">{{ ($documentName ?? $key) }} — {{ ($languageName ?? $locale) }}</h1>
        @endif

        {{-- Whether a human has signed off on these exact bytes, on the screen where that happens.
             It reached this view and was rendered nowhere, so a reviewed draft looked exactly like
             an unreviewed one as soon as the status line was replaced by the next action. Labeled
             rather than shown as a bare word — see the WireKit twin. --}}
        @if ($reviewState !== null)
            <p>{{ __('legal-consent::ui.admin_review_state') }}
                <strong>{{ __(\Pushery\LegalConsent\Enums\ReviewState::from($reviewState)->label()) }}</strong></p>
        @endif

        {{-- WCAG 4.1.3: the result of Save / Translate / Mark reviewed is announced here. Always in
             the DOM so a live region added together with its text still announces. --}}
        <p role="status" aria-live="polite" wire:key="legal-text-editor-status"><span wire:key="legal-text-editor-status-{{ $statusNonce }}">{{ $status }}</span></p>

        {{-- A region of its own for the wait, beside the one above. Once an action has run for a second it
             says that the action is still running, as the WireKit buttons do: the button reports the wait
             only through `aria-busy`, which a screen reader does not announce. The region stays in the
             page, because one inserted together with its text is not announced, and Livewire keeps the
             line hidden until the second has passed. --}}
        <div role="status" aria-live="polite" class="legal-consent-busy-status"><span class="legal-consent-busy" wire:loading.delay.longest wire:target="save, saveAndRelease, translate, markReviewed, discard, confirmRelease, publishTranslation, publishFirst, releaseDeemed">{{ __('legal-consent::ui.working') }}</span></div>

        {{-- WCAG 4.1.3: the stale-source warning stays always-present and only its inner text is gated,
             so a staleness that flips true as the result of a Livewire action is still announced (an
             @if that inserts the whole role="alert" with its text would not be). --}}
        <p role="alert" aria-live="assertive" wire:key="legal-text-editor-stale">@if ($staleNotice ?? null){{ __($staleNotice) }}@endif</p>

        {{-- Plain-stub editor: a textarea bound straight to the property. The WireKit variant swaps
             in <x-wirekit::editor> with the same wire:model (see the published stub). This stub ships
             no CSS — when you skin it, give text inputs font-size >= 16px (iOS zooms on focus below
             that) and interactive controls a >= 24px hit target (WCAG 2.5.8). --}}
        <label for="legal-text-body">{{ __('legal-consent::ui.admin_body_label') }}</label>
        <textarea id="legal-text-body" wire:model="body" rows="20"></textarea>

        <div>
            <button type="button" wire:click="save" wire:loading.attr="aria-busy" wire:target="save">{{ __('legal-consent::ui.admin_save') }}</button>
            @if (($releaseModes ?? []) !== [])
                {{-- The focus comes back here when the dialog this button opens closes, by its Cancel or
                     by the release it confirms, as the WireKit twin's modal hands it back to its trigger.
                     The dialog leaves the page with the render that closes it, and the focus inside it
                     would fall to <body>. The button remembers that the dialog was open and takes the
                     focus once it no longer is, so a page that never opened the dialog keeps its focus
                     where it is. --}}
                <button type="button" wire:click="saveAndRelease" wire:loading.attr="aria-busy" wire:target="saveAndRelease"
                    x-data="{ dialogWasOpen: false }" x-effect="$wire.releaseDialog ? dialogWasOpen = true : dialogWasOpen && $el.focus()">{{ __('legal-consent::ui.admin_save_and_release') }}</button>
            @endif

            {{-- Disabled while a translation of this draft runs, and it names the wait: a second press
                 would pay a per-call translator again for the same text. A press that arrives inside
                 the round trip is answered by the component instead. `?? false` for the standalone
                 render, as on the poll above. --}}
            @unless ($isSource)
                <button type="button" wire:click="translate" wire:loading.attr="aria-busy" wire:target="translate" @disabled($translating ?? false)>{{ ($translating ?? false) ? __('legal-consent::ui.admin_translate_running') : __('legal-consent::ui.admin_translate', ['locale' => $sourceLanguage]) }}</button>
            @endunless

            {{-- Only while there is something to stamp — see the WireKit twin for why. Both views
                 carry the same capability: a consumer on the plain stub is reading the same sign-off
                 screen. --}}
            @if ($reviewState !== null && $reviewState !== 'reviewed' && ! ($translating ?? false))
                <button type="button" wire:click="markReviewed" wire:loading.attr="aria-busy" wire:target="markReviewed">{{ __('legal-consent::ui.admin_mark_reviewed') }}</button>
            @endif

            {{-- Only where it can do something — a translation that has a draft. See the WireKit
                 twin for why the source is excluded.

                 No confirmation here, and that is stated rather than left to be discovered. This
                 stub names no framework and needs no JavaScript, so it has no dialog to put one
                 behind, and `confirm()` renders outside any design system and is not something a
                 package should inject into a consumer's page. A host that wants the step wraps this
                 control; the WireKit twin ships it. --}}
            @if (! $isSource && $reviewState !== null)
                <button type="button" wire:click="discard" wire:loading.attr="aria-busy" wire:target="discard">{{ __('legal-consent::ui.admin_discard') }}</button>
            @endif
        </div>

        {{-- Only where silence can bind: an informational page binds nobody, and the publisher
             refuses every mode for it but the silent one. A caller that passes no such value
             keeps the form, as before. --}}
        {{-- What a release in the chosen mode would do, shown before it happens.

             The focus moves into the dialog when it opens, as the WireKit twin's modal moves it into
             itself: otherwise it stays on the button that was pressed, and a keyboard or screen reader
             user is not told that a dialog opened below it. `x-init` rather than `x-effect`, because
             the dialog is inserted anew each time it opens, so the move happens once per opening and
             not again when a choice inside the dialog renders the screen anew. --}}
        @if (($releaseDialog ?? false) && is_array($releaseSummary ?? null))
            <div role="dialog" aria-labelledby="legal-release-title" tabindex="-1" x-init="$el.focus()">
                <h2 id="legal-release-title">{{ __('legal-consent::ui.admin_release_dialog_title', ['document' => $documentName ?? $key]) }}</h2>
                <fieldset>
                    <legend>{{ __('legal-consent::ui.admin_release_dialog_mode') }}</legend>
                    @foreach ($releaseModes as $available)
                        <label>
                            <input type="radio" name="releaseMode" value="{{ $available }}" wire:model.live="releaseMode">
                            {{ __('legal-consent::ui.admin_release_modes.'.$available.'.label') }}
                        </label>
                        <p>{{ __('legal-consent::ui.admin_release_modes.'.$available.'.consequence') }}</p>
                    @endforeach
                </fieldset>
                <dl>
                    <dt>{{ __('legal-consent::ui.admin_release_dialog_languages') }}</dt>
                    <dd>{{ implode(', ', $releaseSummary['languages']) }}</dd>
                    @if ($releaseSummary['left_out'] !== [])
                        <dt>{{ __('legal-consent::ui.admin_release_dialog_left_out') }}</dt>
                        <dd>{{ implode('; ', $releaseSummary['left_out']) }}</dd>
                    @endif
                    <dt>{{ __('legal-consent::ui.admin_release_dialog_version') }}</dt>
                    <dd>{{ $releaseSummary['version'] }}</dd>
                    <dt>{{ __('legal-consent::ui.admin_release_dialog_heading') }}</dt>
                    <dd>{{ $releaseSummary['heading'] }}</dd>
                    @if ($releaseSummary['sentence'] !== null)
                        <dt>{{ __('legal-consent::ui.admin_release_dialog_sentence') }}</dt>
                        <dd>
                            {{ $releaseSummary['sentence'] }}
                            @if ($releaseSummary['generic'])
                                <small>{{ __('legal-consent::ui.admin_release_dialog_generic_sentence', ['locale' => $locale]) }}</small>
                            @endif
                        </dd>
                    @endif
                    <dt>{{ __('legal-consent::ui.admin_release_dialog_dates') }}</dt>
                    <dd>{{ $releaseSummary['dates'] }}</dd>
                    @if ($releaseSummary['regime'] !== null)
                        <dt>{{ __('legal-consent::ui.admin_release_dialog_regime') }}</dt>
                        <dd>{{ $releaseSummary['regime'] }}</dd>
                    @endif
                </dl>
                <p>{{ __('legal-consent::ui.admin_release_dialog_reviewer', ['language' => $languageName ?? $locale]) }}</p>
                <button type="button" wire:click="$set('releaseDialog', false)">{{ __('legal-consent::ui.cancel') }}</button>
                <button type="button" wire:click="confirmRelease" wire:loading.attr="aria-busy" wire:target="confirmRelease">{{ __('legal-consent::ui.admin_release_dialog_confirm') }}</button>
            </div>
        @endif

        {{-- A language never published while another holds a version in force goes out under that version. --}}
        @if (($translationVersion ?? null) !== null)
            <h2>{{ __('legal-consent::ui.admin_translation_heading', ['language' => $languageName ?? $locale]) }}</h2>
            <p>{{ __('legal-consent::ui.admin_translation_explainer', ['language' => $languageName ?? $locale, 'version' => $translationVersion]) }}</p>
            <button type="button" wire:click="publishTranslation" wire:loading.attr="aria-busy" wire:target="publishTranslation">{{ __('legal-consent::ui.admin_translation_submit') }}</button>
        @endif

        {{-- A text never published goes out at once, in the mode of its type; the objection window is not offered for it. --}}
        @if ($firstPublication ?? false)
            <h2>{{ __('legal-consent::ui.admin_first_publication_heading') }}</h2>
            <p>{{ __('legal-consent::ui.admin_first_publication_explainer.'.($firstPublicationMode ?? 'active_reconsent')) }}</p>
            <button type="button" wire:click="publishFirst" wire:loading.attr="aria-busy" wire:target="publishFirst">{{ __('legal-consent::ui.admin_first_publication_submit') }}</button>
        @endif

        @if (($offersDeemedRelease ?? true) && ! ($firstPublication ?? false))
        {{-- Release with an objection window, a deemed-consent change (§ 308 Nr. 5 BGB).
             It lives here and not on the manager grid: a release that binds people by their
             silence is a per-change legal call, not a one-click action on an overview. The same
             release is available from the command line.

             Plain form controls with no JavaScript: `type="date"` is what a browser already gives
             a keyboard and a screen reader for free, and this stub ships no CSS or JS by design.

             The three dates and the regime are required, and they say so through `aria-required`
             rather than `required`: there is no form here for a browser to hold back, and the
             component names every empty field itself when the button is pressed. Each label carries
             the asterisk of a required field for the eye, as the WireKit twin's labels do, hidden
             from a screen reader, which hears "required" from the control. --}}
        <h2>{{ __('legal-consent::ui.admin_deemed_heading') }}</h2>
        <p>{{ __('legal-consent::ui.admin_deemed_explainer') }}</p>

        <div>
            <label for="legal-deemed-announce">{{ __('legal-consent::ui.admin_deemed_announce') }}<span class="legal-consent-required-mark" aria-hidden="true">*</span></label>
            <input id="legal-deemed-announce" type="date" wire:model.live="announceAt" aria-required="true" @if (isset($window['announce'])) min="{{ $window['announce'] }}" @endif>

            <label for="legal-deemed-deadline">{{ __('legal-consent::ui.admin_deemed_deadline') }}<span class="legal-consent-required-mark" aria-hidden="true">*</span></label>
            <input id="legal-deemed-deadline" type="date" wire:model.live="objectionDeadline" aria-required="true" @if (isset($window['deadline'])) min="{{ $window['deadline'] }}" @endif>

            <label for="legal-deemed-enforce">{{ __('legal-consent::ui.admin_deemed_enforce') }}<span class="legal-consent-required-mark" aria-hidden="true">*</span></label>
            <input id="legal-deemed-enforce" type="date" wire:model.live="enforceAt" aria-required="true" @if (isset($window['enforce'])) min="{{ $window['enforce'] }}" @endif>

            {{-- The minimum the dates are held to, with the rule that sets it. --}}
            @if (($window['lead'] ?? '') !== '')
                <p id="legal-deemed-lead">{{ $window['lead'] }}</p>
            @endif

            {{-- The classification, and it sits with the dates rather than apart from them because
                 one release carries both. The five controls around it schedule the change; these
                 two say what kind of change it is, which is what a deemed release is later argued
                 from. A `<select>` for the regime because the publisher refuses one it does not
                 know, and free text for the class because the publisher takes any and the command
                 line already calls it a tag. --}}
            <label for="legal-deemed-regime">{{ __('legal-consent::ui.admin_deemed_regime') }}<span class="legal-consent-required-mark" aria-hidden="true">*</span></label>
            <select id="legal-deemed-regime" wire:model.live="regime" aria-required="true" aria-describedby="legal-deemed-regime-hint">
                <option value="">{{ __('legal-consent::ui.admin_deemed_regime_none') }}</option>
                {{-- The publisher's own list, read from it rather than written out here: it
                     refuses a regime it does not know, so a second vocabulary on this screen would
                     be free to drift -- and the drift shows up as a refusal on a release somebody
                     has already scheduled.

                     Read as the constant, not through a component method. `$this` is bound only
                     while Livewire renders this view, and a published stub has to render wherever
                     an application puts it: rendered directly, `$this->regimes()` fails with
                     "Using $this when not in object context". --}}
                @foreach (\Pushery\LegalConsent\Support\LegalDocumentPublisher::REGIMES as $available)
                    <option value="{{ $available }}">{{ __('legal-consent::ui.admin_regimes.'.$available.'.name') }}</option>
                @endforeach
            </select>
            <p id="legal-deemed-regime-hint">@if (in_array($regime ?? '', \Pushery\LegalConsent\Support\LegalDocumentPublisher::REGIMES, true)){{ __('legal-consent::ui.admin_regimes.'.$regime.'.description') }}@endif</p>

            <label for="legal-deemed-change-class">{{ __('legal-consent::ui.admin_deemed_change_class') }}</label>
            <input id="legal-deemed-change-class" type="text" wire:model="changeClass" maxlength="{{ \Pushery\LegalConsent\Support\LegalDocumentPublisher::CHANGE_CLASS_MAX_LENGTH }}" aria-describedby="legal-deemed-change-class-hint">
            <p id="legal-deemed-change-class-hint">{{ __('legal-consent::ui.admin_deemed_change_class_hint') }}</p>

            <label for="legal-deemed-termination">
                <input id="legal-deemed-termination" type="checkbox" wire:model="offersTermination" aria-describedby="legal-deemed-termination-hint">
                {{ __('legal-consent::ui.admin_deemed_offers_termination') }}
            </label>
            <p id="legal-deemed-termination-hint">{{ __('legal-consent::ui.admin_deemed_offers_termination_hint') }}</p>

            <label for="legal-deemed-keeps">
                <input id="legal-deemed-keeps" type="checkbox" wire:model="keepsUnmodified" aria-describedby="legal-deemed-keeps-hint">
                {{ __('legal-consent::ui.admin_deemed_keeps_unmodified') }}
            </label>
            <p id="legal-deemed-keeps-hint">{{ __('legal-consent::ui.admin_deemed_keeps_unmodified_hint') }}</p>

            <button type="button" wire:click="releaseDeemed" wire:loading.attr="aria-busy" wire:target="releaseDeemed">{{ __('legal-consent::ui.admin_deemed_submit') }}</button>
        </div>
        @endif

        <h2>{{ __('legal-consent::ui.admin_preview') }}</h2>
        {{-- The preview renders the already-sanitized stored body — the exact bytes a publish freezes,
             so what you see here is what the subject will see and the ledger will prove. --}}
        {{-- `role="region"`, because a bare `<div>` cannot be named. A div with no role maps to
             `generic`, and ARIA forbids naming a generic element — so browsers and assistive
             technology discard the label, and `admin_preview_label` reached nobody in any of the
             seven locales it is translated into. The preview is a block of rendered legal HTML
             with headings of its own; without a landmark there is nothing to say where it starts. --}}
        {{-- Folded by default, so a long text does not push the release form off the screen.
             `wire:ignore.self` keeps a reader's `open` across a save, which a morph would reset. --}}
        <details wire:ignore.self>
            <summary>{{ __('legal-consent::ui.admin_preview_show') }}</summary>
            <div role="region" aria-label="{{ __('legal-consent::ui.admin_preview_label') }}">{!! $preview !!}</div>
        </details>
    </section>
</div>
