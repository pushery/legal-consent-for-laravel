{{--
    WireKit-native variant of the change banners. Publish with `--tag=legal-consent-wirekit`.

    Built from real `x-wirekit::*` components. Needs `pushery/wirekit` at the floor the provider
    itself applies (`LegalConsentServiceProvider::WIREKIT_MINIMUM`) or newer, and `@wirekitScripts`
    in the layout for the live countdown.

    Three legally distinct banners, never merged into one: an ActiveReconsent countdown (act, or
    access stops), an InfoPush heads-up (nothing to do), and a DeemedConsent objection window
    (silence binds unless you object). Each is a named `region` landmark — an aria-live region
    present at page load never announces, so the banner is made discoverable via landmark
    navigation instead of a live region that would do nothing. Each carries a name of its own,
    because two kinds can stand at once, and a list of landmarks tells them apart by name alone.

    $pending:       list{key, title, version, enforce_from, days_left}  — re-consent countdown
    $informational: list{key, title, version, effective_from, offers_termination} — info-only
    $deemed:        list{key, title, version, objection_deadline, objection_date, enforce_from, days_left}
    $consentUrl:    where the subject acts.

    The countdown carries its own `role="timer"` (an implicit aria-live=off), so its ticking value
    is never announced as it ticks — it is safe inside the region landmark above.
--}}
@php
    // A legal deadline is an absolute instant. The countdown is driven by that instant, never a
    // duration: a duration drifts the moment the tab sleeps or the page is cached, and a drifting
    // § 308 Nr. 5 deadline misstates the subject's rights.
    $lcWarn = 7 * 24 * 60 * 60; // the final week reads as urgent

    // No target, no call to action — identical to the plain stub, and to the decision the
    // withdrawal control already carries in consent-settings. A link falling back to `#` reads as
    // an actionable item with a fully worded promise and moves focus to the top of the document
    // when activated. The countdown keeps stating what changes and by when.
    $consentUrl = ($consentUrl ?? '') !== '' ? $consentUrl : null;
@endphp

@if (! empty($pending))
    <x-wirekit::callout intent="warning" role="region" :aria-label="__('legal-consent::ui.banner_label_reconsent')" class="legal-consent-banner">
        <x-wirekit::stack gap="sm">
            @foreach ($pending as $item)
                <x-wirekit::stack :gap="'xs'" class="legal-consent-banner__item">
                    <x-wirekit::text>
                        {{ $item['title'] }} <x-wirekit::text as="span" size="sm" intent="muted">v{{ $item['version'] }}</x-wirekit::text>
                    </x-wirekit::text>

                    {{-- What changed, in the words the notice opened with, and the date to agree by in the
                         notice's own sentence. Both come from the server: the countdown below is drawn by
                         the kit's script, and a page without it still has to say by when. The version is
                         quiet text, as on the settings screen, where a badge is a state. --}}
                    @if (($item['headline'] ?? null) !== null)
                        <x-wirekit::text size="sm">{{ $item['headline'] }}</x-wirekit::text>
                    @endif

                    @if (($item['agree_by'] ?? null) !== null)
                        <x-wirekit::text size="sm">{{ __('legal-consent::notifications.contract.consequence', ['deadline' => $item['agree_by']]) }}</x-wirekit::text>
                    @endif

                    @if (! empty($item['enforce_from']))
                        {{-- `show-seconds="false"`, and the default is `true`. The threshold two
                             lines up is a week and the value on screen is "N days left", so a
                             seconds place would render a digit nobody reads while re-rendering the
                             element once a second — a DOM write and a CSS transition per tick, per
                             open change, on every authenticated page. It is the only continuous
                             client work this package ships, and it buys nothing here.

                             It slows the timer as well. The kit derives its interval from the
                             smallest unit it shows: without seconds that is minutes, so the
                             countdown ticks every 30 seconds rather than every second. From 2.56.0,
                             below the floor these views are served from, it also stops while the tab
                             is hidden. --}}
                        <x-wirekit::countdown
                            :until="$item['enforce_from']"
                            :warn-threshold="$lcWarn"
                            :show-seconds="false"
                            static
                            :expired-text="__('legal-consent::ui.enforced_now')"
                        />
                    @endif

                    @if ($consentUrl !== null)
                        <x-wirekit::button :href="$consentUrl" size="sm" class="self-start">{{ __('legal-consent::ui.review') }}</x-wirekit::button>
                    @endif
                </x-wirekit::stack>
            @endforeach
        </x-wirekit::stack>
    </x-wirekit::callout>
@endif

@if (! empty($informational))
    {{-- Info-only: announced, never gated. `intent="info"` and no CTA — the wording must not
         imply an action the subject does not have to take (WP260 rev.01 Rz. 30-31). So the link
         names the document it opens and nothing else: it used to carry the re-consent label,
         and "Review now" directly after "no action required" asked for the very action this
         banner exists not to ask for. --}}
    <x-wirekit::callout intent="info" role="region" :aria-label="__('legal-consent::ui.banner_label_info')" class="legal-consent-banner legal-consent-banner--info">
        <x-wirekit::stack gap="sm">
            @foreach ($informational as $item)
                <x-wirekit::text>
                    {{ $item['title'] }}
                    <x-wirekit::text as="span" size="sm" intent="muted">v{{ $item['version'] }}</x-wirekit::text>
                    — {{ __('legal-consent::ui.updated_note') }}
                    @if ($consentUrl !== null)
                        <x-wirekit::link :href="$consentUrl">{{ __('legal-consent::ui.read_document', ['title' => $item['title']]) }}</x-wirekit::link>
                    @endif
                </x-wirekit::text>
                @if (($item['headline'] ?? null) !== null)
                    <x-wirekit::text size="sm">{{ $item['headline'] }}</x-wirekit::text>
                @endif
            @endforeach
        </x-wirekit::stack>
    </x-wirekit::callout>
@endif

@if (! empty($deemed))
    {{-- Deemed consent: the objection window. The countdown is the § 308 Nr. 5 lit. a period —
         the subject must be able to see how long they still have to object. --}}
    <x-wirekit::callout intent="warning" role="region" :aria-label="__('legal-consent::ui.banner_label_deemed')" class="legal-consent-banner legal-consent-banner--deemed">
        <x-wirekit::stack gap="sm">
            @foreach ($deemed as $item)
                <x-wirekit::stack :gap="'xs'">
                    <x-wirekit::text>
                        {{ $item['title'] }} <x-wirekit::text as="span" size="sm" intent="muted">v{{ $item['version'] }}</x-wirekit::text>
                    </x-wirekit::text>

                    @if (($item['headline'] ?? null) !== null)
                        <x-wirekit::text size="sm">{{ $item['headline'] }}</x-wirekit::text>
                    @endif

                    @if (! empty($item['objection_date']))
                        {{-- The § 308 Nr. 5 lit. b warning the durable notice carries, word for word. Without
                             it the countdown below reads like a second deadline to agree by, when here it is
                             silence that binds. --}}
                        <x-wirekit::text>{{ __('legal-consent::notifications.deemed.warning', ['deadline' => $item['object_by'] ?? $item['objection_date']]) }}</x-wirekit::text>
                    @endif

                    @if (! empty($item['objection_deadline']))
                        {{-- Same reasoning as the re-consent countdown above, same reason it is
                             restated rather than referenced: these two blocks are legally distinct
                             and a reader arriving at one should not have to find the other. --}}
                        <x-wirekit::countdown
                            :until="$item['objection_deadline']"
                            :warn-threshold="$lcWarn"
                            :show-seconds="false"
                            static
                            :expired-text="__('legal-consent::ui.objection_closed')"
                        />
                    @endif

                    @if ($consentUrl !== null)
                        <x-wirekit::button :href="$consentUrl" size="sm" class="self-start">{{ __('legal-consent::ui.object_review') }}</x-wirekit::button>
                    @endif
                </x-wirekit::stack>
            @endforeach
        </x-wirekit::stack>
    </x-wirekit::callout>
@endif
