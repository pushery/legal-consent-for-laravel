<div>
    {{-- A named landmark region so the whole admin surface is reachable by assistive tech. --}}
    {{-- Left out where the embedding page titles itself (`:heading="false"`), the same switch the
         consent panel carries. The landmark then takes its name directly rather than pointing at a
         heading that is no longer in the document: `aria-labelledby` at a missing id names nothing,
         and an unnamed region is not an improvement on a duplicated title.
         `?? true` for a render outside the component, which passes no such flag. --}}
    <section @if ($heading ?? true) aria-labelledby="legal-text-manager-heading" @else aria-label="{{ __('legal-consent::ui.admin_heading') }}" @endif>
        @if ($heading ?? true)
            <h1 id="legal-text-manager-heading">{{ __('legal-consent::ui.admin_heading') }}</h1>
        @endif

        {{-- Status: a live region, so a screen reader hears the result of a release (or why it did
             not happen) right after the action — WCAG 4.1.3. It is always present in the DOM (an
             aria-live region added at the same time as its text is not announced).

             tabindex="-1" + x-effect is the focus half, and it is not decoration here. The release
             button of this view takes effect on one click, without a confirmation (the WireKit twin
             asks in a dialog), and it stays where it is; the focus move takes a keyboard user from
             it to the outcome of an irreversible action. wire:key alone cannot do it: the element is
             always present and Livewire morphs it rather than replacing it, so nothing re-runs.
             x-effect re-runs whenever $wire.statusNonce changes — exactly when a release sets it.
             Same pattern as consent-settings and reconsent-form; this screen was the one left out. --}}
        {{-- `status`/`polite`, not `alert`/`assertive`, and the focus move is why. `role="alert"`
             implies an assertive live region, and this same element also receives focus — so
             assistive technology says the message twice: once as a live-region interruption, once
             as the name of the newly focused element. Dropping the focus move instead would leave a
             keyboard user on the button, away from the outcome of an irreversible action, which is
             worse.
             The focus move is already immediate, so politeness costs no urgency.
             This also brings the screen in line with the other three status regions of the package,
             which have used `status` + focus all along. The WireKit twin was raised to `assertive`
             to match this one; both are lowered together, because two twins of one screen must not
             disagree about how loudly a release is announced. --}}
        <p role="status" aria-live="polite" tabindex="-1" wire:key="legal-text-manager-status"
            x-effect="$wire.statusNonce > 0 && $el.focus()"><span wire:key="legal-text-manager-status-{{ $statusNonce }}">{{ $status }}</span></p>

        {{-- A region of its own for the wait, beside the one above. Once an action has run for a second it
             says that the action is still running, as the WireKit buttons do: the button reports the wait
             only through `aria-busy`, which a screen reader does not announce. The region stays in the
             page, because one inserted together with its text is not announced, and Livewire keeps the
             line hidden until the second has passed. --}}
        <div role="status" aria-live="polite" class="legal-consent-busy-status"><span class="legal-consent-busy" wire:loading.delay.longest wire:target="releaseAll">{{ __('legal-consent::ui.working') }}</span></div>

        <p>{{ __('legal-consent::ui.admin_policy') }}</p>

        {{-- The grid has Document + one column per locale + Release, so it can exceed a narrow
             viewport. A keyboard-focusable horizontal-scroll region keeps it reachable without
             forcing whole-page horizontal scrolling (WCAG 1.4.10 Reflow). --}}
        {{-- A size container as well, so the release row below can hold its control in the part of
             the grid a reader sees: `100cqi` there is this region's visible width. --}}
        {{-- Named for what it holds, not after the screen. The section around it already carries the
             heading's words, and two landmarks under one name are two entries in a screen reader's
             landmark list that cannot be told apart. --}}
        <div role="region" aria-label="{{ __('legal-consent::ui.admin_grid_label') }}" tabindex="0" style="overflow-x: auto; container-type: inline-size;">
        {{-- The legend. This matrix carries one column per locale, so the widest state word
             decides the table's width -- and the words are sentences. The cell carries the short
             form, its `title` the long one, and this line explains every short form that differs
             from its long wording, once, for a reader who has no pointer to hover with. A short form
             that is its long wording has no entry: the component leaves it out of $keyLine. The
             WireKit twin does the same with an accessible name, which a `title` alone is not. --}}
        <p>
            @foreach ($keyLine as $entry){{ $entry['short'] }} = {{ $entry['long'] }}@if (! $loop->last) · @endif @endforeach
        </p>

        {{-- What the two review words mean, which the line above cannot say: their short form is
             their long wording, so the line leaves them out. The half that matters is the
             second sentence of the first -- reviewing publishes NOTHING. On the one screen whose
             product is that a person vouched for these exact bytes, "Reviewed" reading as "done,
             live" is the most expensive confusion available, and it goes wrong in both directions:
             a text believed live that is not, or a release pressed because it seemed to have
             happened already. The second answers the question that follows immediately -- why the
             release is held while my own language is finished. In the WireKit twin that answer
             otherwise stood only behind its confirm dialog, which nobody opens while they still have
             the question, and both twins carry the two sentences so the screens say the same.

             Override either with an empty string to drop it, the same way every other ui.* key
             here can be overridden. --}}
        @foreach (['review_state_reviewed', 'review_state_draft'] as $state)
            @if (__('legal-consent::ui.'.$state.'_description') !== '')
                <p>{{ __('legal-consent::ui.'.$state) }}: {{ __('legal-consent::ui.'.$state.'_description') }}</p>
            @endif
        @endforeach

        <table>
            <thead>
                <tr>
                    <th scope="col">{{ __('legal-consent::ui.admin_document') }}</th>
                    @foreach ($locales as $locale)
                        <th scope="col">{{ $locale }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($keys as $key)
                    <tr wire:key="row-{{ $key }}">
                        <th scope="row">{{ $documentNames[$key] ?? $key }}</th>
                        @foreach ($locales as $locale)
                            @php($cell = $rows[$key][$locale])
                            <td>
                                @if (! $cell['written'] && $cell['url'] !== null)
                                    <a href="{{ $cell['url'] }}" aria-label="{{ $cell['label'] }}" title="{{ __('legal-consent::ui.admin_not_written') }}">{{ __('legal-consent::ui.admin_not_written_short') }}</a>
                                @elseif (! $cell['written'])
                                    <span title="{{ __('legal-consent::ui.admin_not_written') }}">{{ __('legal-consent::ui.admin_not_written_short') }}</span>
                                @else
                                    @if ($cell['url'] !== null)
                                        <a href="{{ $cell['url'] }}" aria-label="{{ $cell['label'] }}" title="{{ __($cell['review_state_label']) }}">{{ __($cell['review_state_label'].'_short') }}</a>
                                    @else
                                        <span title="{{ __($cell['review_state_label']) }}">{{ __($cell['review_state_label'].'_short') }}</span>
                                    @endif
                                    @if ($cell['machine'])
                                        <span title="{{ __('legal-consent::ui.admin_machine') }}"> · {{ __('legal-consent::ui.admin_machine_short') }}</span>
                                    @endif
                                    @if ($cell['stale'])
                                        <span title="{{ __('legal-consent::ui.admin_needs_update') }}"> · {{ __('legal-consent::ui.admin_needs_update_short') }}</span>
                                    @elseif ($cell['unpublished_changes'])
                                        <span title="{{ __('legal-consent::ui.admin_unpublished') }}"> · {{ __('legal-consent::ui.admin_unpublished_short') }}</span>
                                    @endif
                                @endif
                                {{-- The first state of the cell is the link to the editor, as in the WireKit
                                     twin, and the states after it stay text: one link per cell, named in
                                     full. Each branch opens and closes its own element, because Livewire
                                     marks where each condition starts and ends, and an element opened under
                                     one condition and closed under another would hold the end of the first
                                     and the start of the second.

                                     Nothing is rendered until `admin.editor_route` names a route, and
                                     that is unchanged rather than a leftover: the package brings no
                                     admin routes, so with no name configured anything here would have
                                     to point at `#` — a link with a fully worded promise standing in a
                                     screen reader's link list, one per cell, that only scrolls the page
                                     back to its top when activated.

                                     With a name configured the href is real, so none of that applies —
                                     and the accessible name names the document, the locale and the
                                     states, because an `aria-label` replaces the content it sits on. --}}
                            </td>
                        @endforeach
                    </tr>
                    {{-- Its own row, across all columns. As the last column of a grid that is
                         documents x locales, the only control on this screen would sit past the right
                         edge of the visible table on a phone, reachable solely by scrolling the table
                         sideways, with the reasons a blocked release gives out there beside it. The
                         locales that share a reason are grouped under it, which keeps the row short.

                         `colspan` counts the locale columns plus the document column. With no release
                         column of its own, the grid stays as narrow as its locales allow.

                         The cell spans the whole grid, so on a phone with many locales it is far wider
                         than the visible part, and a reader who scrolls sideways to the last locale
                         scrolls the control away. Its content is held at the visible left edge: sticky,
                         and no wider than the scrolling region (`100cqi`). As wide as the cell, a sticky
                         hold has no room to move, which is why one on the cell's content alone changed
                         nothing at fourteen locales.

                         The cell's inline padding moves into the hold. A sticky box cannot leave its
                         cell's content box, and scrolled to the far end that box stops one padding short
                         of the visible edge, so a hold as wide as the region would be pushed back by
                         exactly that much. --}}
                    <tr wire:key="release-{{ $key }}">
                        <td colspan="{{ count($locales) + 1 }}" style="padding-inline: 0;">
                            <div style="position: sticky; inset-inline-start: 0; box-sizing: border-box; max-inline-size: 100cqi; padding-inline: var(--padding-wk-x-md, 0.75rem); display: flex; flex-direction: column; align-items: flex-end; gap: var(--gap-wk-xs, 0.25rem); text-align: end;">
                            @if ($rows[$key]['_release']['ready'])
                                {{-- Per-document accessible name: with N rows, N buttons all reading
                                     "Release all locales" are indistinguishable in a screen reader's
                                     button list (WCAG 2.4.6) — the same rule this package already
                                     enforces for the withdraw control. --}}
                                <button type="button" aria-label="{{ __('legal-consent::ui.admin_release_all').' — '.($documentNames[$key] ?? $key) }}" wire:click="releaseAll({{ json_encode($key, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }})" wire:loading.attr="aria-busy" wire:target="releaseAll({{ json_encode($key, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }})">{{ __('legal-consent::ui.admin_release_all') }}</button>
                                @if (($rows[$key]['_release']['headings'] ?? []) !== [])
                                    <p id="headings-{{ $key }}">{{ __('legal-consent::ui.admin_release_headings', ['headings' => implode(', ', array_map(fn (string $locale, string $heading): string => ($languageNames[$locale] ?? $locale).' „'.$heading.'“', array_keys($rows[$key]['_release']['headings'] ?? []), array_values($rows[$key]['_release']['headings'] ?? [])))]) }}</p>
                                @endif
                                {{-- Visible before the click: the languages this release leaves out keep the
                                     version they already have live, so leaving them out is a decision
                                     somebody saw. --}}
                                @if ($rows[$key]['_release']['left_out'] !== [])
                                    <p id="left-out-{{ $key }}">{{ trans_choice('legal-consent::ui.admin_release_leaves_out', count($rows[$key]['_release']['left_out']), ['languages' => implode(', ', array_map(fn (string $locale): string => $languageNames[$locale] ?? $locale, $rows[$key]['_release']['left_out']))]) }}</p>
                                @endif
                            @else
                                {{-- The blocking reasons stay outside aria-describedby on a disabled
                                     button (a disabled control is skipped, so its description is never
                                     announced) — they are rendered as visible text below instead.
                                     The id below is therefore a styling hook only. It is deliberately
                                     not an aria target: pointing a describedby at it would restore the
                                     association this comment exists to prevent. --}}
                                <button type="button" disabled aria-label="{{ __('legal-consent::ui.admin_release_all').' — '.($documentNames[$key] ?? $key) }}">{{ __('legal-consent::ui.admin_release_all') }}</button>
                                {{-- Grouped by reason, for the measurement recorded in the WireKit twin:
                                     per-locale lines made a blocked row 210 px tall at seven locales, and
                                     nothing about the column was ever too narrow. Every locale still
                                     appears, beside the reason it shares. --}}
                                <ul id="blocking-{{ $key }}" role="list">
                                    @foreach (\Pushery\LegalConsent\Support\BlockingReasonGroups::of($rows[$key]['_release']['blocking']) as $reason => $blockedLocales)
                                        <li>{{ $reason }}: {{ implode(', ', $blockedLocales) }}</li>
                                    @endforeach
                                </ul>
                            @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    </section>
</div>
