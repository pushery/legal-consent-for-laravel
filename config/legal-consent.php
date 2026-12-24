<?php

declare(strict_types=1);

use Pushery\LegalConsent\Content\Drivers\DraftDocumentSource;
use Pushery\LegalConsent\Content\Drivers\MarkdownFilesDriver;
use Pushery\LegalConsent\Support\EnvSwitch;

/*
|--------------------------------------------------------------------------
| How a published copy of this file is merged
|--------------------------------------------------------------------------
|
| This package merges the file it ships under the one you published, and it descends
| into maps. A key a later release adds inside a block you already published therefore
| arrives with its default, instead of reading as null. Four things are worth knowing
| before you shorten your copy:
|
|   - A list is yours whole. Recursion stops at any list on either side, because a list
|     merged by index would give back what you removed: narrow `routes.api_middleware`
|     to one entry and one entry is what runs. An empty array means "none".
|   - `documents` is a registry, and which documents it holds is yours. One you deleted
|     stays deleted, even while this file still ships it; one you kept still receives a
|     field a later release adds to it.
|   - An explicit null you wrote stays null.
|   - A cached configuration is not merged at all. After an update, run
|     `php artisan config:cache` again, or the cache keeps what it had.
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Locales
    |--------------------------------------------------------------------------
    |
    | `locales` is the set legal documents are published in: the admin screens show one column
    | per entry, the document route serves them, and a publish to any other locale is refused.
    | An empty list means `default_locale` alone.
    |
    */
    'default_locale' => 'de',
    'locales' => ['de', 'en'],
    'fallback_locale' => 'de',

    /*
    |--------------------------------------------------------------------------
    | Document registry
    |--------------------------------------------------------------------------
    |
    | The documents this app manages. Each has a source (see `sources` below) and
    | a legal_basis — the load-bearing distinction:
    |   - contract        Art. 6(1)(b): mandatory, blocking, not withdrawable.
    |   - 'acknowledgement'  Art. 13:    mandatory, "zur Kenntnis genommen", never
    |                                    "ich willige ein".
    |   - consent          Art. 6(1)(a): a real consent — voluntary, never required
    |                                    (Kopplungsverbot Art. 7(4)), withdrawable.
    |   - informational                  a page you must publish but nobody agrees to:
    |                                    Impressum (§ 5 DDG), cookie policy, accessibility
    |                                    statement. It uses the same editor, review gate and
    |                                    frozen publishing as the rest, and never appears at
    |                                    registration, never gates access, never sends a
    |                                    notice, and falls back to your default_locale when
    |                                    a translation is missing.
    |
    | Whether a document needs an explicit opt-in follows from its legal basis — it is
    | derived at publish time, never configured: only a real consent may be opt-in, and it
    | always must be. Set the basis correctly and the rest follows.
    |
    | Every registered document except an `informational` one appears on the registration
    | form. That is the default because a document that asks something has to be asked
    | before an account exists. Three ways out, and they are not interchangeable:
    |
    |   - The page binds nobody — an Impressum, a cookie policy, an accessibility
    |     statement. Use `legal_basis => 'informational'`. It leaves the form, the gate and
    |     the notice sweeps together, which is right: a record saying someone "accepted the
    |     Impressum" asserts a consent that does not exist in law.
    |   - The document does bind, but not at sign-up — you acknowledge it later, in-app.
    |     Add `'ask_at_registration' => false`. It leaves the rules, the checklist and the
    |     recorder together, and nothing else changes: a mandatory document still gates, so
    |     the subject meets it at the re-consent screen instead. This moves when it is
    |     asked, never whether.
    |   - The document is concluded by the customer an account stands for, not by each
    |     person: a data processing agreement a workspace signs. Add
    |     `'concluded_by' => App\Models\Workspace::class`. No person is asked for it, not
    |     at sign-up, not by the gate, the banner or the settings screen. Accept it for the
    |     workspace, `Consent::accept($workspace, 'dpa', $context)`, and give that model
    |     `Notifiable` with a `routeNotificationForMail()` naming who reads its notices.
    |
    */
    'documents' => [
        'terms' => [
            'source' => 'markdown',
            'legal_basis' => 'contract',
        ],
        'privacy' => [
            'source' => 'markdown',
            'legal_basis' => 'acknowledgement',

            // Does one control on your form cover this page together with others? "I accept the
            // terms and have read the privacy policy" is an ordinary sign-up line, and then there
            // is one checkbox, so there is one field. Name it here, on every document behind it,
            // and the validation rules, the checklist your form is built from and the evidence
            // check all ask for the control you actually rendered.
            //
            // Without this, each document derives `legal_{key}`, and a collective line leaves you
            // two bad options: render a field nobody sees, or take a warning on every single
            // registration whose own hint names a completely different cause.
            //
            // Documents behind one control collapse into one rule while they agree. A mandatory
            // document and a real consent cannot share one: the first needs `accepted`, and
            // requiring the second is the coupling Art. 7(4) forbids, so that registry is refused
            // at boot rather than resolved to whichever document was read last. Give the consent
            // its own control.
            //
            // The validation message of a shared control is the first configured document's. All
            // of them are mandatory by then, so none is wrong — only less complete than a line
            // naming four pages deserves. Word it yourself if that matters to you.
            //
            // The hidden content-hash field stays named after the document (`legal_{key}_hash`),
            // because it carries one version's fingerprint: four pages behind one checkbox render
            // one control and, if you want the accept-time guard, four hidden fields.
            // 'registration_field' => 'legal_terms',

            // Does a missing translation of this page fall back? Off by default: a release then
            // covers every configured locale at once, and every reader reads their own language.
            // On, and a reader of a locale nobody has translated yet is shown the version the
            // gate already holds them to — `fallback_locale`, then `default_locale` — and a
            // release covers the locales that have a text. The ledger row names the locale that
            // was shown, and the dialog says which language the text is in.
            //
            // Only for an `acknowledgement`. A contract and a consent bind, and binding somebody to
            // a text in a language they may not read is refused whatever this says;
            // `legal-consent:doctor` reports an entry that asks.
            // 'locale_fallback' => true,
        ],
        'newsletter' => [
            'source' => 'drafts',
            'legal_basis' => 'consent',
        ],
        // A published page that binds nobody. Registering it costs you nothing at
        // sign-up — that is the whole point of the `informational` basis. The key is
        // `imprint` because the rest of this catalog is English and `lang/*/titles.php`
        // already headed it that way; every key here is an example you rename freely.
        'imprint' => [
            'source' => 'markdown',
            'legal_basis' => 'informational',

            // Does your registration form show this page? A single checkbox naming a privacy
            // policy, an imprint, a cookie notice and an accessibility statement together is an
            // ordinary form, and then you want to know per page which version somebody saw.
            // Off by default: an informational page binds nobody, so nothing is written down
            // unless you say your form shows it.
            //
            // It stays informational. It never gates anything, never appears as outstanding, and
            // a new version of it never blocks a sign-in — you get the state and a way to write
            // it, and whether you ask for a second look is yours to decide.
            //
            // Both keys or neither. `registration_wording` is the sentence your form puts next to the page,
            // stored verbatim, because this page carries none of its own: nothing here asks the
            // reader for anything, so the only truthful sentence is the one you showed. Set the
            // flag without it and this document is not covered — a configuration that does
            // nothing, which you find, rather than a registration that fails, which they do. The
            // exception is a form that builds its sentence per request and hands it to
            // recordRegistrationConsent() as `shownWordings`: then the flag is enough.
            //
            // It is written only where the form's control for the page was rendered and ticked:
            // `legal_imprint`, or the shared checkbox named in `registration_field` above. A page
            // that binds nobody gets no validation rule, so an empty box is a "no" the person may
            // give, and a registration without the control acknowledges nothing and logs which
            // field it missed.
            // 'acknowledge_at_registration' => true,
            // 'registration_wording' => 'I have read the imprint.',
            //
            // For a page that is never on your sign-up form — a confirmation inside a checkout,
            // shown before every purchase — use the general pair instead. It says the same thing
            // about the ledger and nothing at all about registration, so the sign-up flow leaves
            // it alone. `acknowledge_at_registration` above implies this one. The wording is optional
            // here: acknowledge() stores the sentence you pass it.
            // 'acknowledgeable' => true,
            // 'acknowledgment_wording' => 'I understand the creator provides this service.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Content sources
    |--------------------------------------------------------------------------
    |
    | Where legal texts come from.
    |
    | `markdown` is the recommended default (git-diffable, PR-reviewable, zero database).
    |
    | `drafts` is the admin-maintained store: texts are edited in your own screens, a human
    | reviews the exact bytes, and only then can a publish freeze them. The gate lives in the
    | source itself, so `php artisan legal-consent:publish` cannot bypass it either.
    |
    | Any other source is your own class implementing
    | Pushery\LegalConsent\Content\LegalDocumentSource — name it as the `driver` and it is
    | resolved from the container.
    |
    */
    'sources' => [
        'markdown' => [
            'driver' => MarkdownFilesDriver::class,

            // null = the app's `resources/legal`, resolved from the container when the driver is
            // built. Writing `resource_path('legal')` here instead would put an absolute path into
            // a file that gets cached: `config:cache` stores the evaluated value, so a cache built
            // in one directory (a deploy release folder, a container image, a colleague's machine)
            // would keep pointing at that one afterwards.
            'path' => null,
        ],
        'drafts' => [
            'driver' => DraftDocumentSource::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Markdown rendering
    |--------------------------------------------------------------------------
    */
    'markdown' => [
        'html_input' => 'strip',
        'allow_unsafe_links' => EnvSwitch::read(env('LEGAL_CONSENT_ALLOW_UNSAFE_LINKS'), false, 'LEGAL_CONSENT_ALLOW_UNSAFE_LINKS'),
        // How deep CommonMark nests blocks. Anything below 1 keeps the shipped 20: at 0 no block
        // starts at all, and every heading and list of a document renders as plain text.
        'max_nesting_level' => filter_var(
            env('LEGAL_CONSENT_MAX_NESTING_LEVEL', 20),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
        ) ?? 20,
    ],

    /*
    |--------------------------------------------------------------------------
    | Rendered-document cache
    |--------------------------------------------------------------------------
    |
    | The manager caches rendered documents keyed by the source fingerprint, so a
    | content change auto-invalidates. Use a shared store (redis) in production.
    |
    */
    'cache' => [
        'store' => env('LEGAL_CONSENT_CACHE_STORE'),
        // Where the marker of a queued translation lives, null for the default store. The marker
        // keeps the editor from queueing a second translation of the same draft for up to an hour,
        // so name a store of its own that keeps its entries and that a `cache:clear` of the default
        // store does not reach: not the table, the Redis database or the directory the default
        // store uses.
        'state_store' => env('LEGAL_CONSENT_STATE_STORE'),
        // In seconds. `0` caches nothing, so every read renders the source again; a negative
        // number keeps the shipped value.
        'ttl' => filter_var(
            env('LEGAL_CONSENT_CACHE_TTL', 86400),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 0]],
        ) ?? 86400,
        'prefix' => 'legal:doc',

        // How long the gate may keep its cached set of active versions. Only the set is cached,
        // never a subject's satisfaction and never the clock: announce_from and enforce_from are
        // compared with the time on every read, so a scheduled boundary takes effect on time. What
        // this bounds is how long an is_active change made outside a publish (a manual UPDATE, a
        // restored dump) stays unseen. A publish flushes the set at once, and
        // legal-consent:cache-flush does the same for a change of your own. In seconds. `0` caches
        // nothing, at the cost of a query per read; a negative number keeps the shipped value.
        'enforceable_ttl' => filter_var(
            env('LEGAL_CONSENT_ENFORCEABLE_TTL', 60),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 0]],
        ) ?? 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    */
    'notifications' => [
        'channels' => ['mail', 'database'],

        /*
        | A brake on the size of one version's send. When set, the dispatch sweep skips any version
        | whose audience exceeds it — without stamping the watermark, so nothing is lost — and tells
        | you to look before you send:
        |
        |     php artisan legal-consent:dispatch-notices --dry-run
        |     php artisan legal-consent:dispatch-notices --force
        |
        | NULL by default, and that default is deliberate. A limit that ships on would withhold a
        | legally required notice from every installation that never asked for one, and that is the
        | expensive direction: under P2B Art. 3(3) a change implemented without notice is void,
        | while an oversized send is merely expensive. Set it while you find your footing, then
        | decide.
        */
        'max_recipients_per_run' => filter_var(env('LEGAL_CONSENT_MAX_RECIPIENTS_PER_RUN'), FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE),

        /*
        | How often one subject's change notice is attempted. A notice the mail transport refuses is
        | counted against that subject and version, and the next dispatch sweep tries it again,
        | serving only the subjects it failed for, and by mail alone: their other channels had their
        | turn in the first attempt. After this many attempts the sweep stops trying and names the
        | subject's version on every run, with a non-zero exit, for as long as the notice is owed.
        | Correct what it names, the address or the mailer, and run `legal-consent:renotify`, which
        | tries every subject of the version again, on every channel. Anything below 1 keeps the
        | shipped 3, and anything above 32767 counts as 32767, the most the column that counts the
        | attempts holds on PostgreSQL.
        */
        'max_attempts' => filter_var(
            env('LEGAL_CONSENT_NOTICE_MAX_ATTEMPTS', 3),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
        ) ?? 3,

        /*
        | How long a queued change notice counts as on its way, in minutes. Within this window the
        | sweep does not queue the same subject for the same version again, so a run that starts
        | over a queue that has not been worked off does not double it. A notice queued longer ago
        | that was neither delivered nor failed is taken as lost, queued again on every channel, and
        | counted as an attempt. Anything below 1 keeps the shipped 1440, as the sweep reads it.
        */
        'requeue_after_minutes' => filter_var(
            env('LEGAL_CONSENT_NOTICE_REQUEUE_AFTER_MINUTES', 1440),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
        ) ?? 1440,
    ],

    /*
    |--------------------------------------------------------------------------
    | Change descriptions
    |--------------------------------------------------------------------------
    |
    | What a version changed, in your own words, per locale — the content every real change notice
    | leads with. Author it before publishing and the notice carries it; author nothing and the
    | notice is exactly what it was before.
    |
    |     use Pushery\LegalConsent\Facades\ChangeItems;
    |
    |     ChangeItems::for('terms', 'de')
    |         ->headline('Wir haben zwei Auftragsverarbeiter aufgenommen.')
    |         ->impact('Deine Kontodaten werden künftig auch in Irland verarbeitet.')
    |         ->added('Cloudflare, Inc.', partyName: 'Cloudflare, Inc.', partyLocation: 'Irland (EU)', purpose: 'Auslieferung und DDoS-Schutz')
    |         ->restricted('§ 7 Haftung', 'Haftung für einfache Fahrlässigkeit ausgeschlossen.')
    |         ->save();
    |
    | The publish freezes that draft onto the version, in the same transaction, and it can never be
    | edited afterwards — it is the record of what subjects were told.
    |
    | `required` turns the description into a release precondition: a change that owes a notice
    | cannot be released until every locale has one. Off by default, because a package that started
    | refusing existing releases the day it shipped a new field would be forcing a feature rather
    | than offering one. Turn it on once your process is ready for it.
    |
    */
    'change_items' => [
        'required' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | UI variant
    |--------------------------------------------------------------------------
    |
    | Which of the two bundled view sets the package renders. Every screen ships twice: a
    | framework-agnostic one built from bare `<h2>`, `<ul>` and `<li>`, and a WireKit-native one
    | built from real `<x-wirekit::*>` components.
    |
    | `auto` (the default) serves the WireKit set when `pushery/wirekit` is installed and at least
    | the version this package's views are tested against; otherwise the plain set. Before this
    | key existed the WireKit set was reachable only by publishing `--tag=legal-consent-wirekit`,
    | and nothing said so: an unstyled view renders, so no test goes red, no exception is raised
    | and nothing is logged. A WireKit application therefore served raw HTML on its consent
    | screens — including the re-consent gate, the one screen a subject cannot get past — and the
    | only way to notice was to look.
    |
    | The version floor is the reason `auto` checks more than presence. A Blade component tag
    | compiles unconditionally, so switching a consumer onto views that name a component their
    | installed WireKit does not have would turn a silent styling bug into a hard exception —
    | and on the gate, at the moment a legal change lands. The package only ever auto-serves
    | views it has proven against; below the floor it stays plain and `legal-consent:doctor`
    | says why.
    |
    | `plain` and `wirekit` pin the choice regardless of what is installed. Pin `wirekit` to run
    | the themed set against a WireKit below the floor — deliberately, having read the above.
    |
    | A view you publish into `resources/views/vendor/legal-consent` still wins over both: your
    | copy is checked first, exactly as before.
    |
    */
    'ui' => [
        'variant' => 'auto',

        // Icons for the buttons of the consent settings panel in the WireKit views, as WireKit icon
        // names ('undo', 'check'). Null leaves a button without an icon, which is how the panel has
        // always rendered. The plain views have no icon component and ignore both.
        'icons' => [
            'withdraw' => null,
            'grant' => null,
        ],

        // Open a document's text in a dialog over the consent form, instead of leaving the page
        // for it. WireKit views only — the plain stub deliberately needs no JavaScript.
        //
        // Needs `routes.fragment`, and does nothing without it. The dialog fetches the text from
        // that address on first open rather than inlining it — the fragment route was built for
        // exactly this, and for the reason the guide gives: a form can name four documents, a
        // privacy notice is tens of kilobytes, and in the normal case the reader opens none of
        // them, so inlining all four is a large certain cost for an uncommon benefit on the page
        // whose load time decides whether somebody registers at all.
        //
        // The link stays a link either way, and that is not a detail. A consent binds only where
        // the full text was reachable before agreeing (§ 305 Abs. 2 BGB), and a dialog opened by
        // script is not reachable without script. The dialog is therefore an improvement on top of
        // an anchor that works without it — never a replacement for one, and never a `#`.
        'wording_dialog' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Machine translation
    |--------------------------------------------------------------------------
    |
    | Binding `Pushery\LegalConsent\Contracts\LegalTextTranslator` enables the editor's
    | "Translate" action. Turn `queue` on and the action returns immediately and a job does the work.
    |
    | Off by default, because off is the behavior that needs no infrastructure — an application
    | without a queue worker keeps working exactly as before.
    |
    | Turn it on if your translator is a language model. A privacy notice is ~15 kB of text, which is
    | an ordinary length for one and a long time for a model, and an inline call that outlasts the
    | request ends it in a 500. The duration is not this package's to know — the translator is your
    | binding, and might answer in microseconds or in minutes — which is why the answer is not a
    | longer timeout but a request that does not wait.
    |
    */
    'translation' => [
        'queue' => false,

        // Which lane the job takes, and it is a separate question from whether it queues at all.
        // Both null keep today's behavior exactly: the default connection and its default queue.
        //
        // A minutes-long call does not belong beside an application's short jobs. Horizon's
        // published configuration gives `supervisor-1` a 60-second timeout, and Laravel's default
        // redis connection a `retry_after` of 90, against a job built for minutes, so turning
        // `queue` on there trades a 500 for a worker killed at its timeout. Raising that supervisor's timeout is not the answer
        // either: it would apply to every job the application runs, and `retry_after` would have to
        // move with it. Separating the lane is the whole point.
        'connection' => null,
        'queue_name' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Routes
    |--------------------------------------------------------------------------
    |
    | `consent_name` is the named route the enforcement middleware redirects to
    | (your app defines it). The headless JSON API is opt-in via `api`.
    |
    | `return_to_intended` (opt-in): when a re-consent gate is fully cleared, send the
    | subject back to the URL the middleware intercepted (stashed via redirect()->guest),
    | falling back to `home`. Off by default so an existing embed keeps its in-place
    | "all current" confirmation; a settings-page embed never redirects regardless.
    |
    | `web` registers one session-backed route, `POST {web_prefix}/consent/withdraw`, which is
    | what the framework-agnostic settings stub's withdraw button posts to. Turn it on and the
    | presenter starts filling each withdrawable entry's `withdraw_url`; leave it off and the
    | stub renders no withdraw form at all rather than one that goes nowhere.
    |
    | It is separate from `api` because the two answer different callers. The API sits behind the
    | `api` group — no session, no CSRF — and replies 204, which is right for a client and useless
    | for a form: the subject would land on a blank page. This one sits behind `web` + `auth` and
    | redirects back with a flashed confirmation.
    |
    | Withdrawal only. Objecting and terminating stay on the API and the Livewire component; no
    | bundled plain view offers them, and a public session-backed surface is not widened for a
    | case nothing asks for.
    |
    | `api_throttle` is a rate limit this package applies itself, and it is separate from
    | `api_middleware` on purpose. Since Laravel 11 the `api` group carries a limiter only if your
    | application called `throttleApi()` — the name promises nothing — and behind these routes sits
    | an append-only ledger: four write endpoints, no de-duplication, and no pruning by default, so
    | every accepted request is a row that stays. Keeping it out of `api_middleware` means replacing
    | that list (which you are meant to do, to supply your own auth) does not drop the limit with
    | it. The value is passed straight to Laravel's `throttle` middleware, so anything it accepts
    | works: `'60,1'` for sixty a minute, or the name of a limiter you registered. Set it to null
    | to take the limit off entirely.
    |
    | `api_domain` is the host the JSON API answers on, for an application whose machines call it
    | on a host of their own, such as `api.example.test`. Left empty it answers on every host. Only
    | the API takes a host: the withdraw route and the fragment answer a browser on your own pages.
    |
    | `web_throttle` is the same limit for the session-backed writes: the web route above and the
    | actions of the bundled Livewire components (grant, withdraw, object, terminate). They reach
    | the same append-only ledger, and a Livewire request is one POST with a CSRF token — as
    | scriptable as a JSON call. One budget for the whole surface, however it is reached, keyed on
    | the authenticated subject and kept apart from any `throttle:` your own routes apply. Same
    | shape as `api_throttle`; null takes it off.
    |
    */
    'routes' => [
        'consent_name' => 'legal.consent',
        'consent_path' => '/legal-consent',
        'return_to_intended' => false,
        'home' => '/',
        'api' => false,
        'api_prefix' => 'legal',
        'api_middleware' => ['api', 'auth'],
        'api_throttle' => env('LEGAL_CONSENT_API_THROTTLE', '60,1'),
        'api_domain' => env('LEGAL_CONSENT_API_DOMAIN'),
        'web' => false,
        'web_prefix' => 'legal',
        'web_middleware' => ['web', 'auth'],
        'web_throttle' => env('LEGAL_CONSENT_WEB_THROTTLE', '60,1'),

        // Way D — the published text of one document as a fragment, so a dialog on your registration
        // form can hold it instead of navigating the reader away from a half-filled form.
        //
        // Off like every other route here. With it off the consent checkbox's anchor keeps opening
        // your own page, which is the half that carries the clickwrap: a consent binds only where the
        // full text was reachable before agreeing (§ 305 Abs. 2 BGB), and a dialog opened by script
        // is not reachable without script. The dialog goes over that link, never in its place.
        //
        // It adds no exposure. What it returns is the text you already publish at the address the
        // checkbox links to; only the shape differs. It serves published documents only, under a
        // registered key, in a configured locale — a draft is nobody's terms and answers 404.
        //
        // No `auth` in the default stack, deliberately: the reader of a registration form has not
        // signed up yet, and a login wall in front of the terms they are being asked to accept is
        // the failure this whole seam exists to remove.
        'fragment' => false,
        'fragment_prefix' => 'legal',
        'fragment_middleware' => ['web'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Change-notice mail
    |--------------------------------------------------------------------------
    |
    | The seams on the three change notices. Top-level rather than inside `notifications`:
    | they were placed here while this package merged one level deep, and moving them now
    | would strand the value in every published copy that carries them at the top. How the
    | merge works today is described at the top of this file.
    |
    | Every seam is inert by default except `view` and `theme`, and neither of the two writes a
    | line. That matters more here than elsewhere: the notice body is hashed into an
    | append-only proof row, so a seam that changed the mail's lines without being asked for
    | would move the bytes of a document nobody can correct afterwards.
    |
    | `view` — the package's own Markdown shell, one of the two defaults that are not inert.
    | Before it, a German § 126b declaration went out inside Laravel's global template with
    | "Hello!", "Regards," and "If you're having trouble clicking", resolved from your
    | application's translations. Set it to null to go back to that template. It must stay a
    | markdown view: a plain `->view()` renders only its own template, which need not print the
    | notice's lines, while the proof row is still built from them and would certify lines the
    | subject may never have seen.
    |
    | `theme` — the package's theme, the other one: your application's own mail theme, with the
    | notice's text a shade darker and the note on why it arrived smaller and lighter. Set it to
    | null to render the notices with your theme alone.
    |
    | `identity` — § 126b BGB wants "eine lesbare Erklärung, in der die Person des
    | Erklärenden genannt ist". Name yours and it is appended to the notice and therefore to
    | the proof row. Left null, nothing is added and your notices are byte-for-byte what they
    | were. In a multi-tenant application do not use this block: bind your own
    | `ResolvesNoticeIdentity` instead — one global declarant names the wrong legal person in
    | every tenant but one, which is worse than naming none.
    |
    | `notification` — swap a mode's notification class for your own subclass. A value that
    | is not a notification able to render a mail is ignored in favor of the shipped class,
    | rather than killing a queued sweep halfway through with subjects already notified.
    |
    */
    'notice_mail' => [
        'view' => 'legal-consent::mail.notice',
        // The package's theme: your application's mail theme, with the notice set apart from the
        // note under it. Null renders with your theme alone; a plain name resolves against
        // Laravel's themes, a `::`-namespaced one is a view. Publish `legal-consent-mail` to take
        // the styling over.
        'theme' => 'legal-consent::mail.theme',
        'from' => ['address' => null, 'name' => null],
        'reply_to' => null,
        'subject_prefix' => null,
        'subject_effective_date' => false,

        'identity' => [
            'declarant' => null,
            'postal_address' => null,
            'imprint_url' => null,
            'privacy_url' => null,
            'reply_to' => null,
        ],

        'notification' => [
            'active_reconsent' => null,
            'deemed_consent' => null,
            'info_push' => null,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Where a document is readable
    |--------------------------------------------------------------------------
    |
    | This package stores and freezes legal texts; it does not own the pages that
    | display them. Set a resolver and every surface that shows a document — the
    | registration checkboxes, the re-consent gate, and "Your consents" — links its
    | title to the full text. Configure an invokable class-string:
    |
    |   'document_url' => App\\Legal\\DocumentUrl::class,
    |
    | with `__invoke(LegalDocument $document): ?string` returning the URL. It is
    | resolved from the container, so it may take constructor dependencies.
    |
    | Returning null (or leaving this null) renders the title as plain text, which is
    | what every release before 0.13 did. Nothing breaks; the link is absent.
    |
    | It is worth setting. A subject asked to agree, or to withdraw, has to be able to
    | read what they are deciding about: Art. 7(1) and (2) GDPR want consent to be
    | informed and the request intelligible, § 305 Abs. 2 BGB wants the terms
    | retrievable before agreeing, and the re-consent gate is the sharpest case,
    | because there the subject cannot continue until they agree.
    |
    | A closure — `fn ($document) => route('legal', [$document->key, $document->locale])`
    | — also works and is fine while iterating locally. Do not ship one: it makes
    | `php artisan config:cache` fail in the deploy, and nothing before that point
    | reproduces it. `legal-consent:doctor` reports a closure here for that reason.
    | A misconfigured value yields no link rather than a broken one.
    |
    | A top-level key, placed here while this package merged one level deep, and kept here
    | so a published copy that carries it goes on working. How the merge works today is
    | described at the top of this file.
    |
    */
    'document_url' => null,

    /*
    |--------------------------------------------------------------------------
    | Enforcement middleware
    |--------------------------------------------------------------------------
    |
    | While a subject owes a document, the gate stops every route it guards except its
    | own ways out: `logout`, the consent screen, the withdrawal route, the document
    | fragment the wording dialog reads and Livewire's endpoints. `allowlist_routes`
    | and `allowlist_paths` add your own.
    |
    | `rights_routes` is the one list this package asks you to fill. Name the routes
    | where a subject exports or deletes their data — the page that holds the button
    | as well as the action behind it, because a Livewire action on a gated page is
    | unreachable even though its endpoint is not. Access, portability and erasure
    | (Art. 15, 20, 17 GDPR) do not depend on accepting a new text, and a gate standing
    | in front of them makes the acceptance a condition of a right that has none.
    | `legal-consent:doctor` reports a gate with none named, and a name that is no route.
    |
    */
    'middleware' => [
        'allowlist_routes' => [],
        'allowlist_paths' => [],
        'rights_routes' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Gate subject predicate
    |--------------------------------------------------------------------------
    |
    | Which authenticated subjects the enforcement middleware gates. Null gates every
    | authenticated `Model` (the default). Set a predicate — return false to let a subject
    | through — so the gate can be ordered after your own verification / onboarding /
    | suspension gates instead of overtaking them (e.g. do not ask an unverified user for
    | legally-binding consent before they confirm their address). Configure an invokable
    | class-string:
    |
    |   'subject_filter' => App\\Legal\\SubjectFilter::class,
    |
    | with `__invoke(Model $subject): bool`. It is resolved from the container.
    |
    | A closure — `fn ($subject) => ! $subject instanceof MustVerifyEmail || $subject->hasVerifiedEmail()`
    | — also works and is fine while iterating locally. Do not ship one: it makes
    | `php artisan config:cache` fail in the deploy, and nothing before that point
    | reproduces it. `legal-consent:doctor` reports a closure here for that reason.
    | A misconfigured predicate fails safe — the subject stays gated.
    */
    'gate' => [
        'subject_filter' => null,

        /*
        | First-use gating — off by default, and the default is a decision.
        |
        | The gate above enforces a change: a document published as an active re-consent, whose
        | enforcement date has passed, that the subject has not accepted at its current major.
        | It says nothing about a subject who never accepted anything, because a first acceptance
        | is not a change and `notice_mode` — the field the gate filters on — has no opinion to
        | give about it.
        |
        | Turn this on and the middleware also stops a subject who owes a first acceptance of a
        | mandatory document. That is the honest behavior for an application whose sign-up has no
        | consent checkbox — an OAuth-only sign-in, for instance — where the alternative is
        | treating people as having accepted a text they were never shown.
        |
        | It is off by default because turning it on without a screen is a dead end. The
        | middleware sends the subject to `routes.consent_name`, which is allowlisted, so there is
        | no redirect loop — but if that page mounts only the re-consent form, it will tell them
        | "everything current, nothing to do" while the gate keeps stopping them. Mount the form
        | as a first-use gate there:
        |
        |   <livewire:legal-consent.reconsent-form :method="\Pushery\LegalConsent\Enums\ConsentMethod::FirstUseGate" />
        |
        | `legal-consent:doctor` reports the combination.
        */
        'first_use' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Double opt-in
    |--------------------------------------------------------------------------
    |
    | The two halves of a double opt-in are two ledger rows: `Consent::requestConfirmation()`
    | writes an `optin_requested` row, `Consent::confirm()` writes a `confirmed` one. Only the
    | second makes the consent held — the first is a declaration nobody has yet tied to the address
    | it names, which for advertising e-mail is precisely not a valid consent (§ 7 Abs. 2 UWG with
    | Art. 7 DSGVO, and the burden of proof is the controller's under Art. 7(1)).
    |
    | `confirm_within` is how long a request stays confirmable — an English relative time ('7 days',
    | '48 hours') or an ISO 8601 duration ('P7D'), or null for no limit. Null is the default because a
    | limit nobody chose would start refusing confirmations an application was already accepting. A
    | value that names no positive period makes `Consent::confirm()` refuse with this key's name,
    | and `legal-consent:doctor` reports it. LEGAL_CONSENT_DOUBLE_OPT_IN_CONFIRM_WITHIN sets it from
    | the environment; an empty value counts as unset.
    |
    | Set it and you get the ledger-side half of what a signed URL's expiry does inside the link.
    | An application that signs its confirmation links has that check twice, which is harmless; one
    | that does not has it exactly once, which is the case this key is for.
    |
    | A confirmation is refused for two further reasons regardless of this setting: there is no
    | pending request (already confirmed, withdrawn, or never made), or a new major version was
    | published in between — confirming that one would freeze a text the subject never read.
    |
    */
    'double_opt_in' => [
        'confirm_within' => env('LEGAL_CONSENT_DOUBLE_OPT_IN_CONFIRM_WITHIN'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Registration integration
    |--------------------------------------------------------------------------
    |
    | Warning: this default is safe only because a registration form validated the tick.
    |
    | For a consent document the recorder checks the submitted field itself and
    | skips the key when it is absent. For a contract or an acknowledgment it
    | does not: those are mandatory, RegistrationRules makes them required, and
    | re-checking here would be a second truth about the same thing. So the
    | recorder accepts them unconditionally and relies on the form.
    |
    | Sign people in through an external provider — OAuth, SSO, an invitation
    | link — and there is no form. The callback carries no such fields, so
    | nothing validated the tick. With this switch on, the first callback writes
    | an acceptance row for every mandatory document without a human having done
    | anything — in the one table whose entire purpose is to prove that a human
    | did.
    |
    | The recorder now says so: recording a mandatory document whose
    | `legal_<key>` field is absent from the request logs a warning naming the
    | keys. It still records them — refusing would break every application whose
    | form names the fields differently — so treat that warning as the signal
    | that this switch is wrong for your sign-in route, not as a failed write.
    |
    | If your application has no registration form, turn this off and capture
    | the first acceptance where it actually happens: an interstitial after
    | authentication and before first use, recorded under
    | ConsentMethod::FirstUseGate.
    |
    | `without_form_fields` decides what that warning is. `warn` (the default) logs and records;
    | `refuse` raises UnevidencedConsentException and records nothing — the recorder resolves every
    | document before its first write, so a registration keeps all of its consents or none.
    |
    | The default is `warn` and not `refuse`, and that is a deliberate asymmetry rather than
    | timidity. The check can only look for the field name `RegistrationRules` generates. An
    | application with its own registration form, naming its fields differently, validates the tick
    | perfectly well and still carries no `legal_terms` on the request — under `refuse` it would get
    | a failed registration the day it updated, on the one path every current consumer uses. A
    | warning to such an application is noise; a refusal is an outage.
    |
    | Turn it on where the flag was written for: a sign-in through an external provider, where there
    | is genuinely no form and no tick, so the alternative to refusing is a proof row asserting
    | something that did not happen. An unrecognized value means `warn` — a typo must never be the
    | thing that starts failing registrations — and `legal-consent:doctor` names it.
    */
    'registration' => [
        'listen_to_registered_event' => true,
        'without_form_fields' => 'warn',
    ],

    /*
    |--------------------------------------------------------------------------
    | Scheduling
    |--------------------------------------------------------------------------
    */
    'schedule' => [
        'dispatch_notices' => true,
        'close_objection_windows' => true,

        // The minute of the hour both sweeps above run at, a whole number from 0 to 59. Minute 0 is
        // when every task that runs each minute or every five, ten or fifteen minutes is due as well,
        // and each due task starts a process of its own, so the sweeps run at 23 unless set here.
        'minute' => 23,

        // Off by default, unlike its two siblings: this sweep deletes. Turning it on is how the
        // `retention_after_end` period stops being a statement and starts being enforced —
        // until then nothing ever removes an expired record. Opt in deliberately, once.
        'prune' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | How long to keep proof after a consent's relevance ends. Default 3 years
    | (§ 31 Abs. 2 OWiG / § 195 BGB). An English relative time such as '3 years',
    | or an ISO 8601 duration such as 'P3Y'. A value that does not put the cutoff
    | at least a day in the past is refused, and the sweep deletes nothing.
    | LEGAL_CONSENT_RETENTION_AFTER_END sets it from the environment; an empty
    | value counts as unset.
    |
    */
    'retention_after_end' => env('LEGAL_CONSENT_RETENTION_AFTER_END', '3 years'),

    // A period of its own for a document whose acceptance has to stay provable for longer,
    // keyed by document key and written like `retention_after_end`: 'partner_terms' =>
    // '10 years' keeps that document's superseded and orphaned records, and its delivery
    // proofs, for ten years. Every other document keeps the default. A value that is not a
    // period is refused, and the sweep deletes nothing.
    'retention_by_document' => [],

    /*
    |--------------------------------------------------------------------------
    | Advance-notice periods (per regime)
    |--------------------------------------------------------------------------
    |
    | Advance-notice periods are per-regime, never one global value — a single number
    | is legally wrong for several regimes. At publish, a scheduled change that owes a notice
    | must give at least the minimum lead for its mode and its regime; the two are combined,
    | not chosen between, because a deemed-consent change under P2B owes both the § 308 Nr. 5
    | benchmark and the Art. 3 standstill. Override per document via `min_lead_days` in
    | `documents` — which may shorten a period only where the law fixes no floor.
    |
    | Which key a change reads:
    |
    |   mode   active re-consent  -> active_reconsent_min_days
    |          deemed consent     -> deemed_consent_min_days
    |          info-only          -> nothing; its regime is the only source
    |          silent editorial   -> nothing; it owes no notice, and declaring a regime on
    |                                one is refused rather than silently ignored
    |
    |   regime psd2_675g -> psd2_min_days      (floor 60 — § 675g Abs. 1 / Art. 54 PSD2)
    |          p2b       -> p2b_standstill_days (floor 15 — Reg. 2019/1150 Art. 3(2))
    |          eecc      -> eecc_min_days       (floor 30 — Dir. 2018/1972 Art. 105(4))
    |
    |          psd2_675g and eecc are also checked on the calendar: the law fixes two months and
    |          one month, which are longer than 60 and 30 days whenever the months before the end
    |          have 31 days.
    |          gdpr      -> privacy_advance_days (no floor: WP260 says "well in advance",
    |                                             which is guidance, not a number)
    |          bgb_agb   -> nothing; § 308 Nr. 5's "angemessene Frist" is the mode benchmark
    |          dcd_327r  -> nothing; § 327r Abs. 2 fixes no number (see below)
    |
    | Every key below is a lead time and every one of them is read. That is the whole rule for
    | this block, and it is why the § 327r Abs. 3 free-termination window is not among them: that
    | window runs from the later of notice and modification, so it is a figure your notice has to
    | state, not a period before anything. It is also fixed at 30 days by statute, so a setting for
    | it would offer to change a number nobody can change. The package neither reads it nor stores
    | it; state it in your own notice text.
    |
    */
    'notice_periods' => [
        'active_reconsent_min_days' => 60, // § 308 Nr. 5 / BGH XI ZR 26/20 grace (also MATERIAL_MIN_LEAD_DAYS)
        'deemed_consent_min_days' => 60,   // the 2-month § 308 / § 675g benchmark
        'psd2_min_days' => 60,             // HARD: § 675g(1) BGB / Art. 54 PSD2 (2 months)
        'p2b_standstill_days' => 15,       // Reg. (EU) 2019/1150 Art. 3 minimum standstill
        'eecc_min_days' => 30,             // Dir. (EU) 2018/1972 Art. 105(4)
        'privacy_advance_days' => 30,      // "well in advance" (WP260) — a sane default, not statutory
    ],

    /*
    |--------------------------------------------------------------------------
    | Durable medium
    |--------------------------------------------------------------------------
    |
    | A disadvantageous or materially-adverse change must be delivered on a durable
    | medium (dauerhafter Datenträger / Textform § 126b BGB; CJEU C-375/15 BAWAG). When
    | `proof` is on, an append-only legal_notices proof row is written for each notice the
    | mail channel has sent, at the moment it sent it. A notice still queued or refused by
    | the transport has none, and a delivery on another channel adds none. Neither has a
    | notice for a mailer that ends on the `log` or `array` transport, which hands the
    | message back as sent and delivers it to nobody: unless the application runs its
    | tests, such a notice is held back before it is sent and counts as failed, and
    | `php artisan legal-consent:doctor` names the mailer. The notice goes out on
    | `notifications.channels`; `channels` here only names the medium the row records,
    | `email` while it lists `mail` and `durable_message` otherwise.
    |
    */
    'durable_medium' => [
        'proof' => true,
        'channels' => ['mail'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Optional features
    |--------------------------------------------------------------------------
    */

    /*
    | Tamper-evidence hash chain. When true, every new ledger row is linked to the
    | subject's previous row via `prev_record_hash`, so a later edit, deletion,
    | insertion, or reorder within a subject's history is detectable. Audit the chain
    | with `php artisan legal-consent:verify-ledger` (non-zero exit on a break). The
    | chain is per-subject. A retention prune re-links the chains it shortens and leaves
    | a chain that fails to verify untouched, so a break reported after a prune was not
    | made by the prune. Combine with the append-only DB trigger (Postgres/MySQL) for the
    | strongest guarantee. Off by default (adds one read per write when on).
    */
    'tamper_evidence' => false,

    /*
    | Optional HMAC secret that keys the tamper-evidence chain. Held outside the database
    | (env / secret store, never in `legal_consents`). When set, row hashes use HMAC-SHA-256
    | instead of a bare SHA-256, so an actor with only table-write access — who does not hold the
    | secret — can no longer re-chain a tampered row into a self-consistent chain the verifier
    | reports as intact (the re-chain gap called out in the tamper-evidence notes). Set it before
    | the first chained row: the rows are append-only and cannot be re-keyed, so changing the secret
    | invalidates prior links. Null keeps the legacy unkeyed hash. Rotation / KMS sourcing is the
    | app's concern — this reads whatever the env provides.
    |
    | Use at least 256 bits from a cryptographic random source — `openssl rand -base64 32`, or
    | `php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'` — and never a passphrase. Every row
    | stores its content beside a MAC over that content, so a copy of this table is an unlimited
    | supply of known plaintext/MAC pairs: an offline guessing attack runs at the attacker's own
    | pace and nothing here can see it. Keep the secret out of the database backup; one that ships
    | in the same dump as the ledger protects nothing from whoever holds the dump.
    */
    'tamper_evidence_key' => env('LEGAL_CONSENT_TAMPER_KEY'),

    /*
    | Text that marks a legal text as a placeholder, written before the real one. An active version
    | whose content, title or acceptance sentence carries one of these markers, or that stands on
    | version 0.0.0, is reported by `php artisan legal-consent:verify-documents`: as a warning, or
    | as a failure with `--placeholders-fail`, the form a release check runs before a launch. The
    | match is case-sensitive. An empty list leaves only the 0.0.0 check.
    */
    'placeholder_markers' => ['LEGAL-PLACEHOLDER'],

    /*
    | Age gate (Art. 8 DSGVO). When enabled, the registration ruleset additionally
    | requires an `age_confirmed` checkbox to be accepted — the minimum-age attestation.
    | `threshold` only shapes the message (the German floor is 16; some member states set
    | 13–16). The package gates on the attestation; verifying the actual age (and handling
    | parental consent below the threshold) remains the consuming app's responsibility.
    */
    'age_gate' => [
        'enabled' => false,
        'threshold' => 16,
    ],

    /*
    | Multi-tenancy. When enabled, legal documents, consents, notices, drafts and change
    | descriptions are scoped to a tenant.
    | Register a resolver in a service provider's boot() that returns the current tenant id:
    |
    |     app(\Pushery\LegalConsent\Support\TenantContext::class)
    |         ->resolveUsing(fn () => auth()->user()?->tenant_id);
    |
    | A resolver that reads the signed-in user yields nothing for a guest, and a new account is a
    | guest while its registration consents are recorded. Name the subject's tenant for that case,
    | or resolve the tenant from the request (a domain, a route parameter) instead:
    |
    |     app(\Pushery\LegalConsent\Support\TenantContext::class)
    |         ->resolveSubjectUsing(fn ($user) => $user->tenant_id);
    |
    | Documents are published, gated, and recorded per tenant; each tenant gets its own
    | active version of a (key, locale). The sweeps (prune, dispatch-notices,
    | close-objection-windows) and the checks (verify-documents, doctor) run across all
    | tenants, and renotify-version repairs a named version in whichever tenant holds it. The
    | five scoped tables carry the tenant in the fixed column `tenant_id`
    | (Pushery\LegalConsent\Support\TenantContext::COLUMN) — there is no config knob for it.
    */
    'tenancy' => [
        'enabled' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin screens
    |--------------------------------------------------------------------------
    |
    | The publishable LegalTextManager / LegalTextEditor Livewire components fail closed: with
    | no ability named here they 404, so the package never exposes an ungated publish button.
    | Opt in by naming a Gate ability the current user must pass; there is no opt-out.
    |
    */
    'admin' => [
        'ability' => null,

        /*
         * The route that edits one document in one locale, by name. Null ships nothing, which is
         * what this package has always done: it brings no admin routes, because where a legal text
         * is edited is your decision. Set it and every cell of the overview becomes a link to that
         * text, so an operator gets from the overview to a document without typing its address.
         *
         * The parameters are filled by position — document first, locale second — so
         * `admin/legal/{document}/{locale}` and `admin/legal/{key}/{lang}` both work. A name that
         * is not registered, or a route these two cannot fill, leaves the cells unlinked rather
         * than turning the overview into an error page; `legal-consent:doctor` reports it.
         */
        'editor_route' => null,

        /*
         * How long, in whole seconds, the database may take to count the people a release reaches,
         * the number the status line names once a release is written. The count reads every consent
         * of the document in the released languages, so it grows with the ledger, and it runs in the
         * request that released. When the time runs out, PostgreSQL and MySQL stop the count, the
         * release stands, and the status line says the count did not finish. 0 skips the count, null
         * waits for it however long it takes. SQLite has no statement timeout and counts to the end
         * under any value above 0.
         */
        'release_count_seconds' => filter_var(
            env('LEGAL_CONSENT_RELEASE_COUNT_SECONDS', 5),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 0]],
        ) ?? 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Replacing the package's models
    |--------------------------------------------------------------------------
    |
    | A host that needs its own relations, scopes or casts on a consent, document, notice, draft
    | or change row subclasses the model and maps it here, keyed by the package class. The package
    | then uses the subclass on every path: every query, every row it writes, and the relations
    | between its models. The ledger's own upkeep is the exception: erasing a subject
    | (`Consent::forget()`) and the retention sweep delete and re-insert ledger and notice rows at
    | their original ids through the query builder, so no model event fires for those rows.
    |
    | The subclass inherits the package's table, its tenant scope and its mass-assignment guard.
    | Keep all three: these rows are the proof of what a subject was told and agreed to, and the
    | package writes them only through its own curated paths.
    |
    | It inherits the write guards as well, whatever it declares itself: a ledger row refuses to
    | change, and a published version refuses to be rewritten, or deleted while consents rest on
    | it. They are registered by traits, so a booted() of your own does not have to call its
    | parent for them to hold.
    |
    | A class that does not exist, or does not extend the package class, is ignored and the
    | package class is used instead. Obeying it would fail in the middle of a request, a queued
    | notice sweep or a consent being recorded.
    |
    */

    'models' => [
        // \Pushery\LegalConsent\Models\LegalConsent::class => \App\Models\LegalConsent::class,
        // \Pushery\LegalConsent\Models\LegalDocument::class => \App\Models\LegalDocument::class,
    ],

];
