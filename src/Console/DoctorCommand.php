<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Console;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Pushery\LegalConsent\Content\AcceptanceWording;
use Pushery\LegalConsent\Content\AwaitsAuthoring;
use Pushery\LegalConsent\Content\Drivers\DraftDocumentSource;
use Pushery\LegalConsent\Content\Drivers\MarkdownFilesDriver;
use Pushery\LegalConsent\Content\RawDocument;
use Pushery\LegalConsent\Content\SourceFactory;
use Pushery\LegalConsent\Contracts\LegalConsentMonitor;
use Pushery\LegalConsent\Enums\DocumentType;
use Pushery\LegalConsent\Enums\NoticeMode;
use Pushery\LegalConsent\Http\Middleware\EnsureLegalConsent;
use Pushery\LegalConsent\LegalConsentServiceProvider;
use Pushery\LegalConsent\Models\LegalConsent;
use Pushery\LegalConsent\Models\LegalDocument;
use Pushery\LegalConsent\Models\Scopes\TenantScope;
use Pushery\LegalConsent\Support\ConcludingParty;
use Pushery\LegalConsent\Support\ConfirmationWindow;
use Pushery\LegalConsent\Support\DocumentMatrix;
use Pushery\LegalConsent\Support\DocumentTitle;
use Pushery\LegalConsent\Support\IntegerSetting;
use Pushery\LegalConsent\Support\LedgerHashChain;
use Pushery\LegalConsent\Support\LegalDocumentPublisher;
use Pushery\LegalConsent\Support\NullMonitor;
use Pushery\LegalConsent\Support\RegistrationConsentRecorder;
use Pushery\LegalConsent\Support\RetentionCutoffs;
use Pushery\LegalConsent\Support\RetentionPeriod;
use Pushery\LegalConsent\Support\SourceLanguageFallback;
use Pushery\LegalConsent\Support\TableLookup;
use Pushery\LegalConsent\Support\TransportDeliverability;
use Pushery\WireKit\WireKitServiceProvider;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Throwable;
use ValueError;

/**
 * Report how a published config file differs from the package's own — without touching it.
 *
 * Publishing `config/legal-consent.php` freezes a copy. The provider merges the shipped file under
 * it recursively ({@see LegalConsentServiceProvider::mergeConfigRecursivelyFrom()}), so a key added
 * inside a block the copy already declares still arrives. Two states are left that the merge cannot
 * reach, and both are invisible until something does not work:
 *
 *  - a stale configuration cache. The provider does not merge while one exists, so a key the
 *    package adds after the cache was built is not "undocumented" at runtime, it is gone until
 *    the cache is rebuilt;
 *  - a key the package has since removed lives on in the published file and still reads like
 *    valid configuration, including entries pointing at classes that no longer exist.
 *
 * This command names both, and deliberately changes nothing. Rewriting the file would discard
 * the operator's own values; `--force`-republishing does the same. Reporting is what a consumer
 * can act on — which is the whole gap, since nothing else in the package looks at config drift
 * (the other commands all check content drift).
 *
 * It also reports the other state nothing else names: a registered document with no published
 * version. That one is not config drift at all — it is what a correct installation looks like
 * before its first publish, and every page built on it renders empty in silence.
 *
 * Its counterpart is a version still active in a language `legal-consent.locales` no longer
 * names, which dropping the language does not withdraw.
 *
 * Exit codes, because a gate step needs them to be a contract rather than a habit:
 * non-zero for a lost key (the runtime is not what the file says) and for a config that is
 * internally contradictory. Zero for a stale key, an unpublished document, a version in a
 * dropped language, and a list the host deliberately keeps shorter — all real findings worth
 * reading, none of which means the configuration is wrong. A step that goes red on a state the
 * operator chose gets switched off, and then the genuine findings go with it. There is no
 * `--ignore` for the same reason in reverse: an escape hatch over the failing class would hollow
 * this out, and the case that needed one was a false positive, which is fixed rather than made
 * suppressible.
 */
#[AsCommand(name: 'legal-consent:doctor')]
final class DoctorCommand extends Command
{
    protected $signature = 'legal-consent:doctor';

    protected $description = 'Report config keys a published file loses or keeps stale, and documents with no published version, without changing anything.';

    /**
     * Blocks that belong to the app, not the package, so a difference is a choice rather than
     * drift. `documents` is the registry a consumer curates: removing the bundled `newsletter`
     * entry is the documented way to not have that document, and reporting it as "missing" would
     * train the reader to ignore this command.
     *
     * Taken from the provider rather than written out again. The two answer the same question —
     * the provider stops merging into these blocks, this command stops judging them — and since
     * the merge stopped, they cannot disagree without being wrong: a block the host owns whole is
     * one whose entries genuinely do not reach the runtime, so a report asking the runtime would
     * name every shipped example they chose not to serve. A copy here would be a second place to
     * change and a first place to forget; a deliberate divergence needs its own reason, written
     * where it is made.
     */
    private const array APP_OWNED = LegalConsentServiceProvider::HOST_OWNED_REGISTRIES;

    /**
     * Is any active version relying on deemed consent while the durable-medium proof is switched
     * off? The two settings are individually valid and jointly contradictory, which is exactly the
     * class of problem a doctor exists to name.
     *
     * Reads the database, not only the config, so it reports a real contradiction rather than a
     * hypothetical one — an installation that never uses deemed consent is not misconfigured. A
     * database that is not migrated yet cannot contradict anything, hence the swallowed failure.
     */
    private function deemedConsentWithoutProof(): bool
    {
        if (config('legal-consent.durable_medium.proof', true)) {
            return false;
        }

        try {
            return LegalDocument::model()::query()
                ->withoutGlobalScope(TenantScope::class)
                ->where('is_active', true)
                ->where('notice_mode', NoticeMode::DeemedConsent->value)
                ->exists();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Config keys holding a Closure, which `php artisan config:cache` cannot serialize.
     *
     * Two keys accept one — `gate.subject_filter` and `document_url` — and both document the
     * closure form first and the caching consequence a couple of lines later. A reader copies the
     * example, not the footnote, so the shape that breaks is the shape that gets used.
     *
     * The failure is distributed in the worst possible way. Locally nothing caches, so it runs, and
     * a test run passes closures without complaint. The first time anyone sees it is `config:cache`
     * in a deploy, at the point where turning back is expensive. Naming it here costs one line of
     * output and moves the discovery to the machine where the closure was written.
     *
     * Reported, never failed on: a closure is entirely valid until someone caches, and plenty of
     * installations never do.
     *
     * @return list<string>
     */
    private function uncacheableKeys(): array
    {
        $found = [];

        foreach (['gate.subject_filter', 'document_url'] as $key) {
            if (config("legal-consent.{$key}") instanceof Closure) {
                $found[] = $key;
            }
        }

        return $found;
    }

    /**
     * Configured (document, locale) combinations with no active published row.
     *
     * A fresh installation has an empty `legal_documents` table, and the read path deliberately
     * does not fall back to the source — so every page built on `Consent::published()` renders
     * empty, with no error and no log. The configuration is correct, the sources are there, and
     * the legal pages are shells. Nothing in the package said so until this arm existed, and the
     * install instructions never named a publish step.
     *
     * @return list<array{0: string, 1: string}> (document key, locale) of every combination without a version
     */
    private function unpublishedCombinations(): array
    {
        try {
            $active = LegalDocument::model()::query()
                ->withoutGlobalScope(TenantScope::class)
                ->where('is_active', true)
                ->get(['key', 'locale'])
                ->map(static fn (LegalDocument $row): string => "{$row->key}|{$row->locale}")
                ->all();
        } catch (Throwable) {
            // Not migrated yet. A schema that does not exist cannot be missing publications, and a
            // doctor that fatals on a fresh checkout helps nobody — this command is most useful
            // exactly when an installation is half-finished.
            return [];
        }

        $missing = [];

        foreach (DocumentMatrix::keys() as $key) {
            foreach (DocumentMatrix::locales() as $locale) {
                if (! in_array("{$key}|{$locale}", $active, true) && ! $this->servedByStandIn($key, $locale, $active)) {
                    $missing[] = [$key, $locale];
                }
            }
        }

        return $missing;
    }

    /**
     * Active versions in a language `legal-consent.locales` does not name.
     *
     * Dropping a language from the list withdraws nothing: its published version stays active, as
     * the record of what was shown and accepted.
     *
     * @return list<array{0: string, 1: string}> (document key, locale), each combination once
     */
    private function activeInDroppedLocales(): array
    {
        try {
            $rows = LegalDocument::model()::query()
                ->withoutGlobalScope(TenantScope::class)
                ->where('is_active', true)
                ->whereNotIn('locale', DocumentMatrix::locales())
                ->select(['key', 'locale'])
                ->distinct()
                ->orderBy('key')
                ->orderBy('locale')
                ->get();
        } catch (Throwable) {
            // A schema that is not migrated yet has nothing published in any language.
            return [];
        }

        $dropped = [];

        foreach ($rows as $row) {
            $dropped[] = [$row->key, $row->locale];
        }

        return $dropped;
    }

    /**
     * Does this document's source publish only what somebody wrote and released?
     *
     * Such a source ({@see AwaitsAuthoring}) has nothing to publish before its text exists, so
     * `legal-consent:publish` is the wrong advice for it. A source that cannot be resolved is not
     * one: its own finding is reported elsewhere, and the publish command names the error.
     */
    private function awaitsAuthoring(string $key): bool
    {
        try {
            return app(LegalDocumentPublisher::class)->sourceFor($key) instanceof AwaitsAuthoring;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * The section on registered documents without a published version.
     *
     * When nothing in the matrix is published, which is the state of every freshly migrated
     * database, one line says so with the size of the matrix. The list is for the case in which
     * part of it is published, because a missing language is what nobody notices otherwise. The
     * advice follows the source: what a source holds is published by the console command, and a
     * source authored by people is written and released first.
     *
     * @param  non-empty-list<array{0: string, 1: string}>  $unpublished  (document key, locale) without a version
     */
    private function reportUnpublished(array $unpublished): void
    {
        $combinations = count($unpublished);
        $documents = count(DocumentMatrix::keys());
        $locales = count(DocumentMatrix::locales());

        $this->newLine();

        if ($combinations === $documents * $locales) {
            $this->warn(OutputFormatter::escape(sprintf(
                'Nothing is published yet: %s × %s, %s without a version.',
                Str::plural('document', $documents, prependCount: true),
                Str::plural('locale', $locales, prependCount: true),
                Str::plural('combination', $combinations, prependCount: true),
            )));
            $this->line('  A page reading `Consent::published()` renders EMPTY until a version is published,');
            $this->line('  with no error and no log. Every freshly migrated database starts here, CI included.');
        } else {
            $this->warn('These documents are registered but have no published version:');
            $this->line('  A page reading `Consent::published()` renders EMPTY for them — no error, no log.');
            $this->line('  Nothing is published in that language, and the document may not fall back to');
            $this->line('  another, so nothing else says it.');
            $this->newLine();

            foreach ($unpublished as [$key, $locale]) {
                $this->line("  <fg=yellow>?</> {$key} ({$locale})");
            }
        }

        $keys = array_values(array_unique(array_column($unpublished, 0)));
        $authored = array_values(array_filter($keys, $this->awaitsAuthoring(...)));

        $this->newLine();

        if (count($authored) < count($keys)) {
            $this->line('  Publish what the sources hold, and leave every existing version as it is:');
            $this->line('  legal-consent:publish --all --only-missing --editorial');
        }

        if ($authored !== []) {
            $this->line('  These take their text from a source written by people, and nothing can be published');
            $this->line(OutputFormatter::escape('  before the text is written and released there: '.implode(', ', $authored)));
            $this->line('  On the drafts store, that happens on the legal-consent.legal-text-manager screen.');
        }

        $this->newLine();
    }

    /**
     * Is a reader of this locale shown another language's version, rather than an empty page?
     *
     * An informational page always is, and an acknowledgment that sets `locale_fallback` is. Both
     * used to be reported here as rendering empty, which was false for the first from the day the
     * fallback existed. The rule is asked, not restated: {@see SourceLanguageFallback}.
     *
     * @param  array<array-key, string>  $active  "key|locale" for every active row
     */
    private function servedByStandIn(string $key, string $locale, array $active): bool
    {
        try {
            $type = DocumentType::fromLegalBasis(DocumentMatrix::legalBasis($key));
        } catch (ValueError) {
            return false;
        }

        $default = config('legal-consent.default_locale', 'de');

        return array_any(SourceLanguageFallback::standInLocales($key, $type, $locale, is_string($default) && $default !== '' ? $default : 'de'), fn (string $candidate): bool => in_array("{$key}|{$candidate}", $active, true));
    }

    /**
     * Registry entries whose `concluded_by` cannot work, each with what keeps it from working.
     *
     * A value that names no model binds nobody, so the document holds no one to it, and a model
     * without Laravel's notification routing cannot be sent the notice a new version owes the
     * parties that accepted the old one. Both contradict the configuration that asked for them, so
     * they fail the run.
     *
     * @return list<array{0: string, 1: string}> the document key and the reason
     */
    private function unconcludableDocuments(): array
    {
        $documents = config('legal-consent.documents');
        $documents = is_array($documents) ? $documents : [];
        $problems = [];

        foreach ($documents as $key => $definition) {
            $party = is_array($definition) ? ($definition['concluded_by'] ?? null) : null;

            if (! ConcludingParty::names($party)) {
                continue;
            }

            $problem = ConcludingParty::problem($party);

            if ($problem !== null) {
                $problems[] = [(string) $key, $problem];
            }
        }

        return $problems;
    }

    /**
     * `middleware.rights_routes` entries that name no registered route.
     *
     * The gate exempts a route by its name, so a typo exempts nothing, and the export or the
     * deletion it was meant to keep open sits behind the gate with a configuration that says
     * otherwise. That is a contradiction rather than a drift, so it fails the run. A value that is
     * not a string cannot name a route either, and is returned as it is so the report can say what
     * it was.
     *
     * @return list<mixed>
     */
    private function unknownRightsRoutes(): array
    {
        $names = config('legal-consent.middleware.rights_routes');

        if (! is_array($names)) {
            return [];
        }

        return array_values(array_filter(
            $names,
            $this->routeIsUnknown(...),
        ));
    }

    /**
     * Whether a configured rights route is no name of a route this application registers.
     *
     * @param  mixed  $name  a value of the package's config, which a host may have set to any type
     */
    private function routeIsUnknown(mixed $name): bool
    {
        return ! is_string($name) || ! Route::has($name);
    }

    /**
     * Does the gate guard a route, while a document that gates is registered and no route is named
     * where a subject exercises a data-protection right?
     *
     * A note rather than a failure. Whether the export and the deletion live behind the gate at all
     * is the application's to know: one that answers such requests by mail, or on a route outside
     * the guarded group, is right to name none. What the package owns is the question, because the
     * gate is its own and nothing else would ask it.
     */
    private function gateWithoutRightsRoutes(): bool
    {
        $declared = config('legal-consent.middleware.rights_routes');

        if (is_array($declared) && array_filter($declared, is_string(...)) !== []) {
            return false;
        }

        $gates = false;

        foreach (DocumentMatrix::keys() as $key) {
            $gates = $gates || in_array(DocumentMatrix::legalBasis($key), ['contract', 'acknowledgement'], true);
        }

        return $gates && $this->gateGuardsARoute();
    }

    /** Is the enforcement middleware on at least one registered route, directly or through a group? */
    private function gateGuardsARoute(): bool
    {
        $router = $this->laravel->make(Router::class);

        foreach ($router->getRoutes()->getRoutes() as $route) {
            foreach ($router->gatherRouteMiddleware($route) as $middleware) {
                if (is_string($middleware) && str_starts_with($middleware, EnsureLegalConsent::class)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The keys of the mandatory documents this installation has published and still serves.
     *
     * @return list<string>
     */
    private function publishedMandatoryKeys(): array
    {
        try {
            $keys = LegalDocument::model()::query()
                ->withoutGlobalScope(TenantScope::class)
                ->where('is_active', true)
                ->where('requires_explicit_optin', false)
                ->whereIn('type', [DocumentType::ContractTerms->value, DocumentType::PrivacyNotice->value])
                ->orderBy('key')
                ->pluck('key')
                ->all();
        } catch (Throwable) {
            // Not migrated yet — the same answer its siblings give. A schema that does not exist
            // has published nothing, and a doctor that fatals on a fresh checkout is useless
            // exactly where it is needed most.
            return [];
        }

        // One key per document identity: the same contract published in seven locales is one
        // thing a subject accepts, and naming it seven times would read as seven problems.
        //
        // The filter and array_values() change nothing observable: `key` is a non-null string
        // column, and the only readers, count() and implode(), ignore array keys. Both stay for the
        // list<string> this returns.
        return array_values(array_unique(array_filter($keys, is_string(...))));
    }

    /**
     * What is worth saying about first-use gating, given what is published and how it is set.
     *
     * Pure on purpose, like {@see describeVariant()}: no config read and no query, so both answers
     * are reachable from a test rather than one of them shipping as prose nobody ever ran.
     *
     * Only one state is reported, and the omission matters. Gating that is switched on is a
     * decision and is left alone. Gating that is off while mandatory documents are published is
     * the state a consumer cannot see: `outstanding()` filters on the notice mode of a version
     * change, so a subject who never accepted anything is not in it, is not counted anywhere, and
     * is served the application as if they had accepted. Nothing goes red, no row is written, and
     * the screen that would have asked them renders "everything current".
     *
     * @param  list<string>  $mandatoryKeys
     * @param  mixed  $firstUseSetting  a value of the package's config, which a host may have set to any type
     * @return array{0: string, 1: list<string>}|null
     */
    public static function describeFirstUseGate(array $mandatoryKeys, mixed $firstUseSetting): ?array
    {
        if ($mandatoryKeys === [] || $firstUseSetting === true) {
            return null;
        }

        return [
            'First-use gating is off, and '.count($mandatoryKeys).' mandatory document(s) are published: '.implode(', ', $mandatoryKeys).'.',
            [
                '  The enforcement middleware asks about a CHANGE. A subject who never accepted any',
                '  of these has had no change, so they are not asked, not counted, and served the',
                '  application as though they had accepted — in a ledger that cannot be corrected.',
                '',
                '  If your sign-up records consent (a checkbox on the registration form), this is',
                '  fine and expected. If it does not — an OAuth-only sign-in, an imported user base —',
                '  set `legal-consent.gate.first_use` to true AND mount the form as a first-use gate',
                '  on your consent route, or those people are never asked:',
                '',
                '      <livewire:legal-consent.reconsent-form :method="\Pushery\LegalConsent\Enums\ConsentMethod::FirstUseGate" />',
                '',
                '  Turning the switch on without that screen is a dead end, not a loop: the consent',
                '  route is allowlisted, so they land there and are told nothing is due.',
            ],
        ];
    }

    /**
     * What is worth saying about which view set is being served, or null when there is nothing.
     *
     * Thin on purpose: it reads the environment and hands the three facts to a pure describer,
     * which decides every answer, the one for a WireKit below the floor included.
     *
     * @return array{0: string, 1: list<string>}|null the headline and its explanation
     */
    private function uiVariantFinding(): ?array
    {
        return self::describeVariant(
            config('legal-consent.ui.variant', 'auto'),
            class_exists(WireKitServiceProvider::class),
            LegalConsentServiceProvider::usesWireKitViews(),
        );
    }

    /**
     * The finding for a given variant setting and a given WireKit situation — no environment, no
     * config, so every combination is reachable.
     *
     * Only the two states a consumer cannot see for themselves are reported. An unstyled view
     * renders — no exception, no log line, no red test — so "WireKit is installed and you are
     * getting the plain views anyway" is exactly the kind of fact that otherwise has to be noticed
     * by eye, on a screen nobody looks at twice.
     *
     * A deliberate `plain` with WireKit installed is not reported: that is a decision, and a doctor
     * that argues with decisions gets ignored on the finding that matters.
     *
     * @param  mixed  $variant  a value of the package's config, which a host may have set to any type
     * @param  bool  $servesWireKit  what the variant resolved to, which for `auto` also carries the
     *                               version floor
     * @return array{0: string, 1: list<string>}|null
     */
    public static function describeVariant(mixed $variant, bool $wireKitInstalled, bool $servesWireKit): ?array
    {
        $known = ['auto', 'plain', 'wirekit'];

        if (! is_string($variant) || ! in_array($variant, $known, true)) {
            return [
                'legal-consent.ui.variant is not one of '.implode(', ', $known).'.',
                [
                    '  It is being treated as `auto`. A typo must not decide which view set you serve',
                    '  without anyone noticing — least of all by meaning `plain`, which is the state this',
                    '  key exists to make visible.',
                ],
            ];
        }

        if ($variant !== 'auto' || ! $wireKitInstalled || $servesWireKit) {
            return null;
        }

        return [
            'WireKit is installed, but the PLAIN consent views are being served.',
            [
                '  `auto` only serves the WireKit views from pushery/wirekit '
                    .LegalConsentServiceProvider::WIREKIT_MINIMUM.' upwards, because a Blade component',
                '  tag compiles unconditionally: serving views that name a component your WireKit does',
                '  not have would turn unstyled markup into a hard exception — on the re-consent gate,',
                '  at the moment a legal change lands.',
                '',
                '  Upgrade pushery/wirekit, or set legal-consent.ui.variant to `wirekit` to serve them',
                '  anyway, having read the line above.',
            ],
        ];
    }

    /**
     * The tamper-evidence posture, when it is weaker than the operator is likely to believe.
     *
     * Two states, and the second is the one nothing else reports. `verify-ledger` says on every
     * run what an intact chain does and does not prove — but somebody only reads that after
     * choosing to run it, and this command is where a posture question belongs.
     *
     * @return list<array{0: string, 1: list<string>}> headline plus explanation, per finding
     */
    private function tamperEvidenceFindings(): array
    {
        // Gated on the feature being on, not on the key being absent. Tamper evidence is opt-in
        // and off by default, so an unkeyed default installation is a choice rather than a gap —
        // warning there would fire on every consumer who never asked for the feature, and a
        // warning that always fires is one nobody reads.
        //
        // Switched ON without a key is the state worth naming: the operator asked for the
        // guarantee and has the weaker half of it.
        if (! filter_var(config('legal-consent.tamper_evidence', false), FILTER_VALIDATE_BOOL)) {
            return [];
        }

        $key = config('legal-consent.tamper_evidence_key');
        $keyed = is_string($key) && $key !== '';
        $findings = [];

        if (! $keyed) {
            $findings[] = [
                'Tamper evidence is ON, but legal-consent.tamper_evidence_key is not set.',
                [
                    '  An actor with table-write access can alter a row and re-chain its successors',
                    '  into a chain that verifies. Keying the hash closes that path; it does not close',
                    '  a tail truncation, which needs the head notarized somewhere else.',
                    '  This is a posture, not a defect — say so deliberately rather than by omission.',
                ],
            ];
        }

        // A key that cannot hold the 256 bits the config asks for. The length is the one thing
        // measurable here: it bounds the key's entropy from above, and a passphrase of any length
        // passes it. Measured as the bytes a `base64:` key decodes to, the way APP_KEY is written.
        if (is_string($key) && $key !== '' && $this->keyMaterialBytes($key) < 32) {
            $findings[] = [
                'legal-consent.tamper_evidence_key holds fewer than 32 bytes, too few for the 256 bits it needs.',
                [
                    '  Every chained row stores its content beside a MAC over it, so a copy of the table',
                    '  lets anybody guess the key offline, at their own pace, and then re-chain history.',
                    '  Generate a key with `openssl rand -base64 32`. Rows already chained keep the key',
                    '  they were written under: the ledger cannot be re-keyed, and `verify-ledger` reports',
                    '  them as broken once the key changes, so decide about that chain before replacing it.',
                ],
            ];
        }

        // Only when keyed: unkeyed the root-proof check would not run anyway, and the finding
        // above already covers that ground. Two warnings for one posture is noise.
        if ($keyed && ! $this->rootBoundaryStamped()) {
            $findings[] = [
                'The chain-root boundary is not stamped, so the root-proof check cannot run.',
                [
                    '  A chain opened by a direct INSERT — fresh token, genesis link, no root proof —',
                    '  is what that check catches, and without the marker `verify-ledger` reports such',
                    '  a ledger as intact. The identical row is caught once the marker exists.',
                    '  Not migrated yet: run the package migrations with the key set; 000024 stamps it.',
                    '  Already migrated: running them again changes nothing. The first consent recorded',
                    '  with the key stamps it, and every row already in the ledger then counts as history.',
                ],
            ];
        }

        $zone = $this->unpinnedSessionTimeZone();

        if ($zone !== null) {
            $findings[] = [
                "Tamper evidence is ON, and the session time zone its chain is hashed under is not pinned: it is '{$zone}' now.",
                [
                    '  A chained row hashes `accepted_at` as the database renders it, and on PostgreSQL and',
                    '  MySQL that rendering follows the session time zone. Laravel sets the zone only from a',
                    '  `timezone` key on the connection; without one the server decides, through its own',
                    '  configuration, a database or role default, or PGTZ in the environment of the process.',
                    '  A change there makes `verify-ledger` report every chained row as broken although none',
                    '  was touched. Set the key to the zone the chained rows were written under, or, before',
                    "  the first chained row, to the application's time zone: 'UTC' on PostgreSQL and '+00:00'",
                    '  on MySQL for an application on UTC. Another zone shifts every recorded moment.',
                ],
            ];
        }

        return $findings;
    }

    /**
     * A shift in seconds as words, before or after: in hours where it is whole hours, in minutes where it is whole
     * minutes, and in seconds otherwise, which a session zone set as an interval or a POSIX offset can come to.
     */
    private function describeShift(int $seconds): string
    {
        $absolute = abs($seconds);
        $minutes = intdiv($absolute, 60);
        $amount = match (true) {
            $absolute % 60 !== 0 => $absolute === 1 ? '1 second' : $absolute.' seconds',
            $minutes % 60 === 0 => intdiv($minutes, 60) === 1 ? '1 hour' : intdiv($minutes, 60).' hours',
            default => $minutes === 1 ? '1 minute' : $minutes.' minutes',
        };

        return $amount.($seconds > 0 ? ' before' : ' after');
    }

    /**
     * How far the ledger connection's session time zone stands from the application's right now, in seconds, or null
     * when the two agree or the engine keeps no session zone.
     *
     * Laravel writes a moment as the wall time of `app.timezone`, without an offset, and PostgreSQL, and MySQL while the
     * moments are TIMESTAMP, read that wall time in the session's zone. Where the two differ, every `accepted_at` is
     * stored that far from the moment of acceptance. Compared as offsets, so two names for one zone agree.
     */
    private function sessionZoneShift(): ?int
    {
        // The model's connection, which is a Connection; the builder's is only the interface, which names no driver.
        $connection = LegalConsent::model()::query()->getModel()->getConnection();

        $seconds = match ($this->momentsFollowTheSessionZone($connection) ? $connection->getDriverName() : null) {
            'pgsql' => $connection->scalar('select extract(timezone from now())::integer'),
            'mysql' => $connection->scalar('select timestampdiff(second, utc_timestamp(), now())'),
            default => null,
        };

        if (! is_numeric($seconds)) {
            return null;
        }

        $shift = (int) $seconds - CarbonImmutable::now()->getOffset();

        return $shift === 0 ? null : $shift;
    }

    /**
     * The session time zone of the ledger's connection, when no `timezone` key pins it.
     *
     * Null on SQLite, which keeps no session zone and renders no offset, for a connection whose
     * configuration carries the key, which Laravel applies when it connects, and on MySQL once migration
     * 000042 holds the moments as DATETIME, which renders them alike in every session.
     */
    private function unpinnedSessionTimeZone(): ?string
    {
        $connection = DB::connection();

        if (config('database.connections.'.$connection->getName().'.timezone') !== null) {
            return null;
        }

        $zone = match ($this->momentsFollowTheSessionZone($connection) ? $connection->getDriverName() : null) {
            'pgsql' => $connection->scalar('show timezone'),
            'mysql' => $connection->scalar('select @@session.time_zone'),
            default => null,
        };

        return is_string($zone) ? $zone : null;
    }

    /**
     * Whether the ledger's moments follow the session time zone on a connection: on PostgreSQL, whose `timestamptz` is
     * read and written in it, and on MySQL while `accepted_at` is a TIMESTAMP. Migration 000042 makes it a DATETIME,
     * which keeps the wall time Laravel writes and renders it alike in every session.
     */
    private function momentsFollowTheSessionZone(Connection $connection): bool
    {
        if ($connection->getDriverName() === 'pgsql') {
            return true;
        }

        if ($connection->getDriverName() !== 'mysql') {
            return false;
        }

        $type = $connection->scalar(
            'select data_type from information_schema.columns where table_schema = database() and table_name = ? and column_name = ?',
            [$connection->getTablePrefix().LegalConsent::model()::query()->getModel()->getTable(), 'accepted_at'],
        );

        return is_string($type) && strtolower($type) === 'timestamp';
    }

    /**
     * Whether the chain-root boundary is stamped in this database. Migration 000024 stamps it when
     * it runs with a key; an installation migrated before the key gets it from the first consent
     * recorded with one.
     */
    private function rootBoundaryStamped(): bool
    {
        if (! TableLookup::exists('legal_ledger_markers')) {
            return false;
        }

        return DB::table('legal_ledger_markers')
            ->where('name', LedgerHashChain::ROOT_BOUNDARY_MARKER)
            ->exists();
    }

    /**
     * A `registration.without_form_fields` value the recorder does not recognize.
     *
     * It falls back to `warn`, which is the safe direction — a typo must never be the thing that
     * starts failing registrations — and that is exactly why it has to be said out loud. An
     * operator who wrote `refuse` with a typo believes they are refusing, and the one state they
     * were guarding against goes on being recorded, in an append-only table.
     */
    private function unknownRegistrationMode(): ?string
    {
        // The literal, for the same reason the provider uses one: an inline default can be read out
        // of the source and compared with the published config file, and a class constant cannot.
        // The constants below are the vocabulary, which is a different job.
        $value = config('legal-consent.registration.without_form_fields', 'warn');

        $known = [
            RegistrationConsentRecorder::WITHOUT_FORM_FIELDS_WARN,
            RegistrationConsentRecorder::WITHOUT_FORM_FIELDS_REFUSE,
        ];

        if (is_string($value) && in_array($value, $known, true)) {
            return null;
        }

        return is_scalar($value) ? (string) $value : get_debug_type($value);
    }

    /**
     * The settings read as a whole number that hold something else, each with the type it holds.
     *
     * Each is read through {@see IntegerSetting}: a string that spells a whole number counts as
     * that number, and any other value counts as unset, so the package's own value applies. That is
     * the right fallback and the wrong silence, because the value in effect reads exactly like one
     * the operator chose. An empty value is how an unset environment variable arrives, so it is
     * not reported.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function unreadableWholeNumbers(): array
    {
        $keys = [
            'admin.release_count_seconds',
            'age_gate.threshold',
            'cache.ttl',
            'cache.enforceable_ttl',
            'notifications.max_attempts',
            'notifications.requeue_after_minutes',
            'notifications.max_recipients_per_run',
        ];

        $settings = [];

        foreach ($keys as $key) {
            $settings[$key] = config("legal-consent.{$key}");
        }

        $periods = config('legal-consent.notice_periods');
        $periods = is_array($periods) ? $periods : [];

        foreach ($periods as $key => $value) {
            $settings["notice_periods.{$key}"] = $value;
        }

        $documents = config('legal-consent.documents');
        $documents = is_array($documents) ? $documents : [];

        foreach ($documents as $key => $definition) {
            if (is_array($definition) && array_key_exists('min_lead_days', $definition)) {
                $settings["documents.{$key}.min_lead_days"] = $definition['min_lead_days'];
            }
        }

        $unreadable = [];

        foreach ($settings as $key => $value) {
            if ($value !== null && $value !== '' && IntegerSetting::from($value) === null) {
                $unreadable[] = [$key, get_debug_type($value)];
            }
        }

        return $unreadable;
    }

    /**
     * An editor route the admin overview was told to link to and cannot.
     *
     * The overview degrades on purpose: a name that is not registered, or one these two parameters
     * cannot fill, leaves the cells unlinked rather than turning a read-only screen into an error
     * page. That is the right behavior and the wrong silence — an operator who set the key sees an
     * overview that looks exactly like one where nobody set it. This is where they find out.
     *
     * Reported, never enforced. Leaving it unset is the shipped default and a complete answer.
     *
     * @return array{0: string, 1: string}|null the configured name and what is wrong with it
     */
    private function unresolvableEditorRoute(): ?array
    {
        $name = config('legal-consent.admin.editor_route');

        if (! is_string($name) || $name === '') {
            return null;
        }

        if (! Route::has($name)) {
            return [$name, 'is not a registered route name'];
        }

        $key = DocumentMatrix::keys()[0] ?? null;
        $locale = DocumentMatrix::locales()[0] ?? null;

        // Nothing registered to link to yet. The route is fine as far as anything here can tell,
        // and inventing a key to probe with would report on a document that does not exist.
        if (! is_string($key) || ! is_string($locale)) {
            return null;
        }

        try {
            route($name, [$key, $locale]);
        } catch (UrlGenerationException) {
            return [$name, 'is registered, but a document key and a locale do not fill its parameters'];
        }

        return null;
    }

    /**
     * The store the document cache actually reads from, when that store is the database.
     *
     * The advice existed and only a docblock carried it. `EnforceableDocumentCache` explains that
     * the enforceable set is asked for four times per request. Its per-request memo answers three
     * of them, and the first read of each locale still goes to the store, which on Laravel's
     * default `database` store is a SELECT against the cache table on every request. A consumer on
     * a default install is in exactly that state, has done nothing wrong, and nothing anywhere
     * tells them.
     *
     * Reported, never enforced: `database` is a legitimate choice on a small install and on a host
     * with no Redis, and a doctor that refuses a working configuration is a doctor people stop
     * running. What it removes is the silence.
     *
     * @return array{0: string, 1: string}|null the resolved store name and where it came from
     */
    private function databaseBackedDocumentCache(): ?array
    {
        $configured = config('legal-consent.cache.store');
        $store = is_string($configured) && $configured !== '' ? $configured : null;
        $origin = $store === null ? 'cache.default' : 'legal-consent.cache.store';

        if ($store === null) {
            $default = config('cache.default');
            $store = is_string($default) ? $default : null;
        }

        // The same answer would come without this return: the lookup below would read
        // `cache.stores..driver`, which is null, and return null all the same. It stays because it
        // says the case out loud.
        if ($store === null) {
            return null;
        }

        // The driver, not the store name. A store called `database` may be backed by anything, and
        // a store called `documents` may be backed by the database — reading the name would be a
        // guess in both directions.
        $driver = config("cache.stores.{$store}.driver");

        return $driver === 'database' ? [$store, $origin] : null;
    }

    /**
     * A configured notification channel that cannot deliver, so a notice about a changed legal text
     * fails at the one moment somebody needed it.
     *
     * Only `database` is answerable from here, and the limit is stated rather than implied.
     * Whether a mailer reaches its host is a question no doctor can answer without sending
     * something, and a check that pretended otherwise would print a green line over a question it
     * never asked — the failure mode this whole command exists against. What is answerable is the
     * one that leaves no trace in the application until a queue worker log is read: `database` is in
     * the channel list and Laravel's `notifications` table was never migrated, so every database
     * notification job fails. A mailer whose transport sends to nobody at all is answerable from
     * the configuration as well: {@see TransportDeliverability::nonDeliveringNoticeMailer()}.
     *
     * The mail is not lost with it, and that changes how loud this is. Laravel dispatches one
     * queued job per channel, so a missing table fails the database job alone, and a retry does
     * not send the mail again. What is lost is the in-app record, on an install that asked for one.
     *
     * Reported, never enforced, like the cache finding above: the exit code of this command is for
     * a configuration that contradicts itself, and this one is merely broken in a way an operator
     * can fix in one migration.
     *
     * @return list<string> the configured channels that cannot deliver, in configured order
     */
    private function undeliverableNotificationChannels(): array
    {
        $configured = config('legal-consent.notifications.channels', ['mail', 'database']);
        $channels = is_array($configured) ? array_values(array_filter($configured, is_string(...))) : [];

        // The same fallback `ChangeNotification::via()` applies, read the same way: an empty or
        // unreadable list means the notification sends on the package's defaults, and a doctor that
        // reported "no channels" there would describe a configuration nothing uses.
        if ($channels === []) {
            $channels = ['mail', 'database'];
        }

        if (! in_array('database', $channels, true)) {
            return [];
        }

        // No `try` around this: databaseFindings() opens the connection before any reader runs and
        // reports the database as unreachable when it cannot, so a guard here would answer a question
        // that is already answered.
        return TableLookup::exists('notifications') ? [] : ['database'];
    }

    /**
     * Everything this report can only learn by asking the database, or null when it could not ask.
     *
     * ## why the whole half is wrapped and not each reader
     *
     * A connection that is refused is refused for all of them, so a guard per reader would answer
     * the same question five times and produce five identical sentences. It is also the honest
     * grouping: what is unknown here is not "the tamper chain" or "the channel" but whether the
     * report could look at the database at all.
     *
     * ## and it is a report, not a failure
     *
     * A deploy pipeline often runs this report in a stage that boots the application and
     * deliberately reaches no external service. Ending on the exception there would turn a
     * configuration check into a failed step with a `Connection refused` in it, which reads as a
     * defect of the package rather than as the state of that stage.
     *
     * So an unreachable database makes these sections say they could not be checked, which is the
     * pattern this report already uses for the mailer: *whether a mailer reaches its host cannot be
     * answered without sending something, and the command says so.* What it must never do is let
     * "could not ask" read as "nothing to report".
     *
     * The shapes are each reader's own, copied from their docblocks rather than guessed at — a
     * type written from memory here would have been a claim about six methods at once.
     *
     * @return array{
     *     firstUse: array{0: string, 1: list<string>}|null,
     *     incoherent: bool,
     *     unpublished: list<array{0: string, 1: string}>,
     *     droppedLocales: list<array{0: string, 1: string}>,
     *     tamper: list<array{0: string, 1: list<string>}>,
     *     zoneShift: int|null,
     *     databaseCache: array{0: string, 1: string}|null,
     *     undeliverable: list<string>,
     * }|null
     */
    private function databaseFindings(): ?array
    {
        try {
            // Asked first and on its own. The readers below treat a failed query as a schema that
            // is not migrated yet, so a connection that cannot be opened has to be ruled out before
            // any of them runs, or it would read as an installation with nothing to report.
            LegalDocument::model()::query()->getConnection()->select('select 1');

            return [
                'firstUse' => self::describeFirstUseGate($this->publishedMandatoryKeys(), config('legal-consent.gate.first_use')),
                'incoherent' => $this->deemedConsentWithoutProof(),
                'unpublished' => $this->unpublishedCombinations(),
                'droppedLocales' => $this->activeInDroppedLocales(),
                'tamper' => $this->tamperEvidenceFindings(),
                'zoneShift' => $this->sessionZoneShift(),
                'databaseCache' => $this->databaseBackedDocumentCache(),
                'undeliverable' => $this->undeliverableNotificationChannels(),
            ];
        } catch (QueryException) {
            // The connection, not the schema. A database that is there but not migrated is a state
            // every reader above already handles on its own — that is the half-finished
            // installation a doctor earns its name on, and swallowing it here would take those
            // findings away from the one installation that needs them most.
            return null;
        }
    }

    /**
     * The headings and acceptance sentences a release would freeze that nobody gave the document,
     * per registered document and configured language.
     *
     * The drafts store takes both from the translations and a Markdown source from the front matter
     * of its file; a source of the application's own names its documents itself and is left alone. A
     * heading that would be the key and a sentence that is not there at all stop a publish. A heading
     * lent by another language and the generic sentence do not, and are named so that somebody
     * decides them before they are frozen.
     *
     * @return list<array{0: string, 1: string, 2: bool, 3: string}> key, locale, whether a publish is
     *                                                               refused over it, the finding
     */
    private function unnamedDocuments(): array
    {
        $findings = [];

        foreach (DocumentMatrix::keys() as $key) {
            try {
                $source = app(SourceFactory::class)->for($key);
            } catch (Throwable) {
                continue;
            }

            if (! $source instanceof DraftDocumentSource && ! $source instanceof MarkdownFilesDriver) {
                continue;
            }

            try {
                $asks = DocumentType::fromLegalBasis(DocumentMatrix::legalBasis($key))->isConsentBearing();
            } catch (ValueError) {
                // A basis nobody can name is reported where the registry is read; this check reads
                // only documents it can tell are asking or not.
                continue;
            }

            foreach (DocumentMatrix::locales() as $locale) {
                $file = null;

                if ($source instanceof MarkdownFilesDriver) {
                    try {
                        $file = $source->resolve($key, $locale);
                    } catch (Throwable) {
                        // No file in this language yet, or one the publish command reports on.
                        continue;
                    }
                }

                $declared = DocumentTitle::declared($key, $locale);
                $title = $file instanceof RawDocument ? $file->title : DocumentTitle::for($key, $locale);

                if ($title === $key && $declared === null) {
                    $findings[] = [$key, $locale, true, $file instanceof RawDocument
                        ? "no `title:` in its front matter, so its heading would be its key, \"{$key}\""
                        : "no title, so its heading would be its key, \"{$key}\""];
                } elseif (! $file instanceof RawDocument && $declared === null) {
                    $findings[] = [$key, $locale, false, "no title in this language, so its heading would be \"{$title}\" from another one"];
                }

                if (! $asks || ($file instanceof RawDocument && $file->uiWording !== null && trim($file->uiWording) !== '')) {
                    continue;
                }

                $sentence = AcceptanceWording::for($key, $locale);

                if ($sentence === null) {
                    $findings[] = [$key, $locale, true, 'no acceptance sentence at all, so it cannot be published'];
                } elseif (AcceptanceWording::own($key, $locale) === null) {
                    $findings[] = [$key, $locale, false, "no acceptance sentence of its own, so it would ask for the generic one, \"{$sentence}\""];
                }
            }
        }

        return $findings;
    }

    /**
     * Whether an entry of the scheduler runs `legal-consent:prune`. Any entry whose command names it
     * counts: the one `legal-consent.schedule.prune` adds, and one the application writes itself,
     * also under a runner that wraps the command.
     */
    private function pruneIsScheduled(): bool
    {
        // schedule-gate-ok: reads the entries to report on them, and registers none
        foreach ($this->laravel->make(Schedule::class)->events() as $event) {
            if (str_contains((string) $event->command, 'legal-consent:prune')) {
                return true;
            }
        }

        return false;
    }

    /** Whether the heartbeat of `legal-consent:prune` reaches the null monitor and nothing else. */
    private function pruneHeartbeatReachesNobody(): bool
    {
        return $this->boundMonitor() instanceof NullMonitor;
    }

    /**
     * The monitor the application binds, read as the contract. The binding is the application's to
     * replace, so the doctor asks about the object the container hands out, whichever class that is.
     */
    private function boundMonitor(): LegalConsentMonitor
    {
        return $this->laravel->make(LegalConsentMonitor::class);
    }

    public function handle(): int
    {
        $variantFinding = $this->uiVariantFinding();
        $unknownMode = $this->unknownRegistrationMode();
        $unreadableNumbers = $this->unreadableWholeNumbers();
        $retentionProblem = RetentionPeriod::problem(
            RetentionPeriod::configured(config('legal-consent.retention_after_end', '3 years')),
            CarbonImmutable::now(),
        );
        $documentRetentionProblems = RetentionCutoffs::problems(config('legal-consent.retention_by_document', []), CarbonImmutable::now());
        $scheduleUnreadable = null;

        // Reading the schedule runs every callback that fills it, and one of them refuses a
        // `legal-consent.schedule.minute` that is no minute of an hour. The doctor reports what
        // stopped it rather than stop with it.
        try {
            $pruneScheduled = $this->pruneIsScheduled();
        } catch (Throwable $exception) {
            $pruneScheduled = false;
            $scheduleUnreadable = $exception->getMessage();
        }

        $pruneUnheard = $pruneScheduled && $this->pruneHeartbeatReachesNobody();
        $confirmWindowProblem = ConfirmationWindow::problem(config('legal-consent.double_opt_in.confirm_within'));
        $editorRoute = $this->unresolvableEditorRoute();
        $uncacheable = $this->uncacheableKeys();
        $refusedFallbacks = SourceLanguageFallback::refusedKeys();
        $unconcludable = $this->unconcludableDocuments();
        $unknownRightsRoutes = $this->unknownRightsRoutes();
        $rightsUndeclared = $this->gateWithoutRightsRoutes();
        $unnamed = $this->unnamedDocuments();
        $unnamedRefused = array_filter($unnamed, static fn (array $finding): bool => $finding[2]) !== [];
        $noticeMailer = app(TransportDeliverability::class)->nonDeliveringNoticeMailer();

        $database = $this->databaseFindings();

        $firstUseFinding = $database['firstUse'] ?? null;
        $incoherent = $database['incoherent'] ?? false;
        $unpublished = $database['unpublished'] ?? [];
        $droppedLocales = $database['droppedLocales'] ?? [];
        $tamperFindings = $database['tamper'] ?? [];
        $zoneShift = $database['zoneShift'] ?? null;
        $databaseCache = $database['databaseCache'] ?? null;
        $undeliverable = $database['undeliverable'] ?? [];

        if ($database === null) {
            $this->newLine();
            $this->warn('Some checks need a database, and this one could not be reached:');
            $this->line('  The published documents, the tamper-evidence chain, the document cache and the');
            $this->line('  `database` notification channel are all read from it, so none of them was checked.');
            $this->line('  Everything below is about your CONFIGURATION, which needs no connection.');
            $this->newLine();
            $this->line('  If this runs in a quality stage that reaches no services on purpose, that is the');
            $this->line('  whole explanation and there is nothing to fix. Run it again where the database is');
            $this->line('  up to get the other half.');
            $this->newLine();
        }

        if ($variantFinding !== null) {
            [$headline, $explanation] = $variantFinding;

            $this->newLine();
            $this->warn(OutputFormatter::escape($headline));

            foreach ($explanation as $line) {
                $this->line(OutputFormatter::escape($line));
            }

            $this->newLine();
        }

        if ($firstUseFinding !== null) {
            [$headline, $explanation] = $firstUseFinding;

            $this->newLine();
            $this->warn(OutputFormatter::escape($headline));

            foreach ($explanation as $line) {
                $this->line(OutputFormatter::escape($line));
            }

            $this->newLine();
        }

        foreach ($tamperFindings as [$headline, $explanation]) {
            $this->newLine();
            $this->warn(OutputFormatter::escape($headline));

            foreach ($explanation as $line) {
                $this->line(OutputFormatter::escape($line));
            }

            $this->newLine();
        }

        if ($zoneShift !== null) {
            $this->newLine();
            $this->error(OutputFormatter::escape('Every accepted_at is stored '.$this->describeShift($zoneShift).' the moment of acceptance:'));
            $this->line(OutputFormatter::escape("  the database's session time zone and the application's ('".date_default_timezone_get()."') stand that far apart."));
            $this->line('  Laravel writes a moment as the wall time of app.timezone, without an offset, and the');
            $this->line('  database reads that wall time in its session time zone. Set `timezone` on the connection');
            $this->line("  to the application's zone before more consents are recorded. Rows written before keep");
            $this->line('  the moment they were stored with.');
            $this->newLine();
        }

        if ($editorRoute !== null) {
            [$routeName, $reason] = $editorRoute;

            $this->newLine();
            $this->warn(OutputFormatter::escape("legal-consent.admin.editor_route is '{$routeName}'."));
            $this->line(OutputFormatter::escape("  It {$reason}."));
            $this->line('  The admin overview links every cell to that route when it can. It cannot, so the');
            $this->line('  cells are plain text — which looks exactly like an installation that never set the');
            $this->line('  key, and is the reason this line exists. The parameters are filled by position:');
            $this->line('  the document key first, the locale second.');
            $this->newLine();
        }

        if ($retentionProblem !== null) {
            $this->newLine();
            $this->error('legal-consent.retention_after_end names no retention period:');
            $this->line(OutputFormatter::escape("  {$retentionProblem}"));
            $this->line('  `legal-consent:prune` refuses to run with it, so nothing past its retention is removed');
            $this->line('  until the value is fixed.');
            $this->newLine();
        }

        if ($documentRetentionProblems !== []) {
            $this->newLine();
            $this->error(OutputFormatter::escape('legal-consent.retention_by_document names no retention period for '.implode(', ', array_keys($documentRetentionProblems)).':'));

            foreach ($documentRetentionProblems as $problem) {
                $this->line(OutputFormatter::escape("  {$problem}"));
            }

            $this->line('  `legal-consent:prune` refuses to run with it, so nothing past its retention is removed');
            $this->line('  until the value is fixed.');
            $this->newLine();
        }

        // Neither finding fails the command: a prune that runs from a cron line or a job is fine,
        // and the doctor cannot see one.
        if ($scheduleUnreadable !== null) {
            $this->newLine();
            $this->warn('The scheduler could not be read, so whether anything runs `legal-consent:prune` is unknown:');
            $this->line(OutputFormatter::escape("  {$scheduleUnreadable}"));
            $this->newLine();
        } elseif (! $pruneScheduled) {
            $this->newLine();
            $this->warn('Nothing in the scheduler runs `legal-consent:prune`:');
            $this->line('  consents and notices past their retention are never deleted. Set');
            $this->line('  legal-consent.schedule.prune to true, or schedule the command yourself. A prune that');
            $this->line('  runs outside the scheduler, from a cron line or a job, is fine; then this is not for you.');
            $this->newLine();
        } elseif ($pruneUnheard) {
            $this->newLine();
            $this->warn('`legal-consent:prune` reports to no monitor:');
            $this->line('  LegalConsentMonitor is bound to the null monitor, so a prune that stops running, or');
            $this->line('  fails every night, goes unnoticed. Bind the contract to your monitoring to hear its');
            $this->line('  heartbeat.');
            $this->newLine();
        }

        if ($confirmWindowProblem !== null) {
            $this->newLine();
            $this->error('legal-consent.double_opt_in.confirm_within names no confirmation window:');
            $this->line(OutputFormatter::escape("  {$confirmWindowProblem}"));
            $this->line('  `Consent::confirm()` refuses with it, so no double opt-in is completed until the');
            $this->line('  value is fixed.');
            $this->newLine();
        }

        if ($unknownMode !== null) {
            $this->newLine();
            $this->warn(OutputFormatter::escape("legal-consent.registration.without_form_fields is '{$unknownMode}', which is not 'warn' or 'refuse'."));
            $this->line('  It falls back to `warn`, so registrations keep working — and that is why this is');
            $this->line('  worth saying: if you meant `refuse`, the one state you were guarding against is');
            $this->line('  still being recorded, into a table nothing can correct afterwards.');
            $this->newLine();
        }

        if ($unreadableNumbers !== []) {
            $this->newLine();
            $this->warn('These settings take a whole number and hold something else, so each one counts as unset:');

            foreach ($unreadableNumbers as [$key, $type]) {
                $this->line("  <fg=yellow>?</> legal-consent.{$key}  <fg=gray>({$type})</>");
            }

            $this->line('  The package value applies in their place, and nothing else says so: an age threshold or');
            $this->line('  a notice period then differs from the one you configured. A number from `env()` arrives');
            $this->line("  as a string and counts when it spells a whole number, as in `env('AGE_GATE_THRESHOLD', 16)`.");
            $this->newLine();
        }

        if ($databaseCache !== null) {
            [$store, $origin] = $databaseCache;

            $this->newLine();
            $this->warn(OutputFormatter::escape("The document cache resolves to '{$store}', which is a database-backed store ({$origin})."));
            $this->line('  The enforceable set is asked for four times in a documented request, once from the');
            $this->line('  gate middleware and three times from the banner. The per-request memo answers three of');
            $this->line('  them, so on this store every request still pays one SELECT against the cache table per');
            $this->line('  locale it reads, for one global fact.');
            $this->line('  Point LEGAL_CONSENT_CACHE_STORE at a store that is not the database (redis, memcached,');
            $this->line('  an in-memory octane store) and the read stops touching it at all.');
            $this->line('  This is a note, not a fault: `database` works, and on a small install it is a reasonable');
            $this->line('  choice. It is here because nothing else says it.');
            $this->newLine();
        }

        if ($uncacheable !== []) {
            $this->newLine();
            $this->warn('These config values are closures, so `php artisan config:cache` will fail:');
            $this->line('  It aborts the whole cache with a LogicException naming the key — in a deploy,');
            $this->line('  after everything else has already passed. Nothing local reproduces it.');
            $this->newLine();

            foreach ($uncacheable as $key) {
                $this->line("  <fg=yellow>?</> legal-consent.{$key}");
            }

            $this->newLine();
            $this->line('  Move the body into an invokable class and configure its class-string instead.');
            $this->line('  Both keys resolve one from the container, so the behavior is unchanged.');
            $this->newLine();
        }

        if ($unpublished !== []) {
            $this->reportUnpublished($unpublished);
        }

        if ($droppedLocales !== []) {
            $this->newLine();
            $this->warn('These versions are active in a language legal-consent.locales no longer names:');
            $this->line('  Dropping a language withdraws nothing: the published version stays active, as the record');
            $this->line('  of what was shown and accepted. There is something to do only if the language is missing');
            $this->line('  from the list by mistake: add it to legal-consent.locales again.');
            $this->newLine();

            foreach ($droppedLocales as [$key, $locale]) {
                $this->line('  <fg=yellow>?</> '.OutputFormatter::escape("{$key} ({$locale})"));
            }

            $this->newLine();
        }

        if ($undeliverable !== []) {
            $this->newLine();
            $this->warn('These notification channels are configured but cannot deliver:');

            foreach ($undeliverable as $channel) {
                $this->line("  <fg=yellow>?</> {$channel} — Laravel's `notifications` table does not exist.");
            }

            $this->line('  Every database notification job fails; the mail of the same notice still goes out,');
            $this->line('  because Laravel queues one job per channel. What is lost is the in-app record.');
            $this->newLine();
            $this->line('  Create the table: php artisan make:notifications-table && php artisan migrate');
            $this->line('  Or drop the channel: legal-consent.notifications.channels');
            $this->newLine();
        }

        // Reported, never enforced, like a channel that cannot deliver. Laravel's own default mailer is
        // `log`, so a fresh install on a developer's machine is in this state, and a deploy step that
        // failed on it would be switched off together with every other finding of this command.
        if ($noticeMailer !== null) {
            [$mailer, $dropping] = $noticeMailer;

            $this->newLine();
            // The name is the host's, from config, so it is printed as text.
            $this->warn(OutputFormatter::escape("The default mailer '{$mailer}' reaches a transport that delivers to nobody, and a notice"));
            $this->warn('goes out on it unless its class names another:');

            foreach ($dropping as $transport) {
                if ($transport === 'log') {
                    $this->line('  <fg=yellow>?</> log — writes the message into the application log.');
                } else {
                    $this->line('  <fg=yellow>?</> array — keeps the message in memory until the process ends.');
                }
            }

            // Read as the listener that holds the notices back reads it, which does so only while the
            // proof is on.
            if (filter_var(config('legal-consent.durable_medium.proof', true), FILTER_VALIDATE_BOOL)) {
                $this->line('  Each notice is held back from it and counts as failed: it is tried again, and after');
                $this->line('  legal-consent.notifications.max_attempts it is reported as unreachable, so no objection');
                $this->line('  window closes on its subject by silence.');
            } else {
                $this->line('  With legal-consent.durable_medium.proof off, the notices go out on it all the same,');
                $this->line('  and nothing records the ones that reached nobody.');
            }

            $this->newLine();

            if (app(TransportDeliverability::class)->legacyDriverDecides()) {
                $this->line('  Laravel reads mail.driver before MAIL_MAILER, and a mail.url beside it that names a');
                $this->line('  transport before mail.driver. Change the one that decides to a transport that sends,');
                $this->line('  or remove both and point MAIL_MAILER at a mailer that sends.');
                $this->line('  Keep log and array out of the list of a failover or roundrobin mailer.');
            } else {
                $this->line('  Point MAIL_MAILER at a mailer that sends, and keep log and array out of the list');
                $this->line('  of a failover or roundrobin mailer.');
            }

            $this->newLine();
        }

        if ($incoherent) {
            // A configuration that is internally contradictory rather than merely drifted: the
            // package cannot lawfully bind anyone by silence without the proof it is told not to
            // write, so close-objection-windows refuses to run. Better to read that here than to
            // discover it from a ledger that stays empty.
            $this->newLine();
            $this->error('Deemed consent is configured, but `durable_medium.proof` is off.');
            $this->line('  Silence binds only where the § 308 Nr. 5 lit. b warning was demonstrably delivered,');
            $this->line('  and that proof is the legal_notices row this setting suppresses. While it stays off,');
            $this->line('  `legal-consent:close-objection-windows` refuses to close any window.');
            $this->newLine();
        }

        if ($rightsUndeclared) {
            $this->newLine();
            $this->warn('The consent gate guards your routes, and no route is named where a subject exports or deletes their data.');
            $this->line('  While a subject owes a document, the gate stops every route it guards except its own');
            $this->line('  ways out. Access, portability and erasure (Art. 15, 20, 17 GDPR) do not depend on');
            $this->line('  accepting a new text, so name the routes that serve them — the page with the button as');
            $this->line('  well as the action behind it:');
            $this->newLine();
            $this->line("      'middleware' => ['rights_routes' => ['profile.edit', 'profile.export']],");
            $this->newLine();
            $this->line('  If your application answers these requests outside the routes the gate guards, there');
            $this->line('  is nothing to change, and this note stays because only you can know that.');
            $this->newLine();
        }

        if ($refusedFallbacks !== []) {
            $this->newLine();
            $this->error('`locale_fallback` is set on a document that binds:');

            foreach ($refusedFallbacks as $key) {
                $this->line("  <fg=red>x</> legal-consent.documents.{$key}");
            }

            $this->line('  A contract and a consent never fall back to another language, so the key does nothing');
            $this->line('  there: a release still covers every configured locale, and a reader of an untranslated');
            $this->line('  one is shown nothing. Binding somebody to a text in a language they may not read is what');
            $this->line('  that refusal prevents. Remove the key, or set the document\'s `legal_basis` to');
            $this->line('  `acknowledgement` if taking notice is all it asks for.');
            $this->newLine();
        }

        if ($unnamed !== []) {
            $headline = 'These documents would be published with a heading or an acceptance sentence nobody gave them:';

            $this->newLine();
            $unnamedRefused ? $this->error(OutputFormatter::escape($headline)) : $this->warn(OutputFormatter::escape($headline));

            foreach ($unnamed as [$key, $locale, $refused, $finding]) {
                $this->line($refused ? "  <fg=red>x</> {$key} in {$locale}: {$finding}" : "  <fg=yellow>?</> {$key} in {$locale}: {$finding}");
            }

            $this->newLine();
            $this->line('  Both are frozen into the version when it is published, and the sentence into every');
            $this->line('  consent given under it. The drafts store takes them from the translations, which');
            $this->line('  Laravel lays over the ones this package ships:');
            $this->newLine();
            $this->line("      lang/vendor/legal-consent/<locale>/titles.php     '<key>' => '…',");
            $this->line("      lang/vendor/legal-consent/<locale>/wording.php    '<key>' => '…',");
            $this->newLine();
            $this->line('  A Markdown source takes them from `title:` and `ui_wording:` in the front matter of its');
            $this->line('  file. `legal-consent:publish` refuses a heading that is only the key, and a document');
            $this->line('  that asks for consent without a sentence.');
            $this->newLine();
        }

        if ($unconcludable !== []) {
            $this->newLine();
            $this->error('`concluded_by` names no model a change notice can reach:');

            foreach ($unconcludable as [$key, $problem]) {
                $this->line("  <fg=red>x</> legal-consent.documents.{$key}: {$problem}");
            }

            $this->line('  The key names the model that concludes the document, a workspace or a team, and keeps');
            $this->line('  it away from every person. A value that names no model binds nobody at all. The notice');
            $this->line('  a new version owes its parties goes through Laravel\'s notification routing, so the');
            $this->line('  model needs `Notifiable` and a `routeNotificationForMail()` that names who reads it.');
            $this->newLine();
        }

        if ($unknownRightsRoutes !== []) {
            $this->newLine();
            $this->error('These `middleware.rights_routes` name no route:');

            foreach ($unknownRightsRoutes as $name) {
                $this->line('  <fg=red>x</> '.(is_string($name) ? $name : get_debug_type($name)));
            }

            $this->line('  The gate exempts a route by its name, so a name that matches nothing exempts nothing,');
            $this->line('  and the export or the deletion it was meant to keep open is behind the gate. Use the');
            $this->line('  name `php artisan route:list` shows.');
            $this->newLine();
        }

        // Every finding folds into one variable, and every return below reads it. Three separate
        // returns each restating the rule is how the legal contradiction fell out of the exit code
        // on the third one: the same deemed-consent-without-proof installation ended 1 or 0
        // depending on whether the published config happened to carry an unrelated stale key.
        $failed = $incoherent || $refusedFallbacks !== [] || $unnamedRefused || $unconcludable !== [] || $unknownRightsRoutes !== [] || $retentionProblem !== null || $documentRetentionProblems !== [] || $confirmWindowProblem !== null || $zoneShift !== null;

        // $this->laravel->configPath() rather than the config_path() helper, as the provider does
        // when it publishes: the path is the application's, so it is asked of the application this
        // command already holds, and it follows an application that moved its config directory.
        // The helper reads the same container one layer further away.
        $publishedPath = $this->laravel->configPath('legal-consent.php');

        if (! is_file($publishedPath)) {
            $this->info('No published config — the package config applies in full, so nothing can drift.');

            return $failed ? self::FAILURE : self::SUCCESS;
        }

        $published = $this->load($publishedPath);
        $package = $this->load(__DIR__.'/../../config/legal-consent.php');

        $lost = $this->lostKeys($package, $published);
        $stale = $this->staleKeys($package, $published);
        $narrowed = $this->narrowedLists($package, $published);

        if ($lost === [] && $stale === [] && $narrowed === []) {
            $this->info('Published config is in sync with the package.');

            return $failed ? self::FAILURE : self::SUCCESS;
        }

        if ($lost !== []) {
            $this->newLine();
            $this->error('These keys exist in the package and do not reach your runtime config:');
            $this->line('  Asked of the runtime, not of your file: this package merges its defaults UNDER a');
            $this->line('  published config recursively, so a key your file omits normally still arrives.');
            $this->line('  These did not, and a STALE config cache is the usual reason — one built before');
            $this->line('  the package added the key. A cached configuration skips the merge and serves');
            $this->line('  what it captured, so the key can only appear after the cache is rebuilt.');
            $this->newLine();

            foreach ($lost as $key => $value) {
                $this->line("  <fg=red>-</> {$key}  <fg=gray>(package default: {$value})</>");
            }
        }

        if ($stale !== []) {
            $this->newLine();
            $this->warn('These keys exist only in your published file — the package no longer defines them:');
            $this->line('  They still read like valid configuration. An entry naming a class that has since');
            $this->line('  been removed fails at resolve time, pointing at your config rather than the upgrade.');
            $this->line('  Named without their values: your file is read with `env()` evaluated, so a value');
            $this->line('  printed here would be the real one from your environment, a secret included.');
            $this->newLine();

            foreach ($stale as $key) {
                $this->line("  <fg=yellow>?</> {$key}");
            }
        }

        if ($narrowed !== []) {
            $this->newLine();
            $this->warn('Your file carries fewer entries than the package default in these lists:');
            $this->line('  A list is ONE value — its length is your decision, not drift. `locales` is which');
            $this->line('  legal documents exist in your app, and adopting the default to silence a check');
            $this->line('  would mean publishing a second binding text. Named here so you can confirm it.');
            $this->newLine();

            foreach ($narrowed as $block => $missing) {
                $this->line("  <fg=yellow>?</> {$block}  <fg=gray>(not in your list: ".implode(', ', $missing).')</>');
            }
        }

        $this->newLine();
        $this->line('Nothing was changed.');
        $this->newLine();
        $this->line('Run `php artisan config:clear` and this command again: a key that arrives then was only');
        $this->line('cached away, and your file needs nothing. Add it by hand only where it stays missing — a');
        $this->line('package default copied into your file stops following the package, which is what the');
        $this->line('merge exists to avoid. Review the stale ones and delete what no longer applies.');

        // Only lost keys are a defect, and that word is earned now: the key is absent from the
        // runtime, not merely from the file. A key the merge still delivers no longer reaches this
        // line at all, which is what takes a permanently red step off a correct configuration.
        // A stale key is hygiene and exits 0 — failing on it would make this command
        // useless in a CI check. The legal contradiction is folded in rather than restated, so
        // config hygiene can never decide it.
        return $failed || $lost !== [] ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Keys the package defines that do not reach the runtime.
     *
     * ## asked of the runtime, not of two files, and that is the whole correction
     *
     * This used to diff the shipped config against the published one and report every key the file
     * did not name, with a sentence that argued from Laravel's `mergeConfigFrom()`: *"the merge is
     * flat, so the published block wins wholesale."* This package does not use that merge for its
     * own config. {@see LegalConsentServiceProvider::mergeConfigRecursivelyFrom()} descends into
     * every map, precisely so a key added inside an already-published block still arrives.
     *
     * So the report named keys that were reaching the runtime perfectly well — and `$lost` drives
     * the exit code, which made it a red step over a configuration with nothing wrong in it.
     *
     * And the advice was worse than the red run. "Copy the missing keys into the matching block"
     * writes package defaults into a published file and freezes them on the day the package
     * improves them — the exact state the recursive merge exists to prevent.
     *
     * Asking the runtime needs no knowledge of how the merge works, and it stays right if that ever
     * changes. It also reports the one case that is genuinely still lost, and which no comparison
     * of two files can see: a stale configuration cache. `config:cache` builds from a full
     * bootstrap, so the merge is in the cached file — but the provider skips merging while a cache
     * exists, so a key the package adds afterwards never arrives until the cache is rebuilt. That
     * is a deployment state, not a file state, and it is the one this report now names.
     *
     * A whole top-level block missing from the published file is not reported — the merge
     * supplies it, so it arrives intact.
     *
     * @param  array<array-key, mixed>  $package
     * @param  array<array-key, mixed>  $published
     * @return array<string, string>
     */
    private function lostKeys(array $package, array $published): array
    {
        $lost = [];

        foreach ($this->comparableBlocks($package, $published) as $block => [$value]) {
            // A list is one value, and the index is order, not identity. Walking into it reported
            // `locales.1` as a lost key whenever the host carried fewer locales than the package —
            // naming a value ("en") that was reaching the runtime perfectly well, at index 0.
            // Sets are compared in narrowedLists() instead, and not as a defect.
            if (array_is_list($value)) {
                continue;
            }

            foreach ($this->flatten($value, $block) as $key => $default) {
                if ($this->has($published, $key)) {
                    continue;
                }

                // The file does not name it. That is a question about documentation until the
                // runtime says otherwise — and only the runtime can, because the merge is what
                // stands between the two.
                if (config()->has("legal-consent.{$key}")) {
                    continue;
                }

                $lost[$key] = $default;
            }
        }

        return $lost;
    }

    /**
     * Top-level lists whose published copy is missing a member of the package default.
     *
     * Reported separately, and never as a failure. For an associative block a missing key is a
     * defect — the runtime is not what the file says. For a list it is usually the decision
     * itself: `locales` is which legal documents exist in this application, and an app that runs
     * in one language carries one. Adopting the package's list to satisfy a check would mean
     * publishing a second binding legal text, which is a worse outcome than the finding.
     *
     * The naming matters too. The old report said the package value "never reaches your runtime
     * config" about a value that did reach it; this one says which member of the default the host
     * does not carry, and asks whether that is intended.
     *
     * @param  array<array-key, mixed>  $package
     * @param  array<array-key, mixed>  $published
     * @return array<string, list<string>>
     */
    private function narrowedLists(array $package, array $published): array
    {
        $narrowed = [];

        foreach ($this->comparableBlocks($package, $published) as $block => [$value, $current]) {
            // A `break` here would behave the same only by accident of the package config:
            // `locales` is its one list and comes before every block, so nothing is left to skip. A
            // list added further down would be skipped silently, which is why this is `continue`.
            if (! array_is_list($value) || ! array_is_list($current)) {
                continue;
            }

            // Scalars only: array_diff compares string casts, and a list holding anything else is
            // not a set of choices an operator made — it is a shape this report has nothing to say
            // about.
            //
            // On the package side the filter, the describe() map and array_values() change nothing
            // observable: its one list holds strings, describe() hands a string back unchanged,
            // and implode() ignores keys. They stay for the list<string> this returns, and on the
            // published side the
            // filter carries real weight, because a hand-edited list can hold an array.
            $missing = array_values(array_map($this->describe(...), array_diff(
                array_filter($value, is_scalar(...)),
                array_filter($current, is_scalar(...)),
            )));

            if ($missing !== []) {
                $narrowed[$block] = $missing;
            }
        }

        return $narrowed;
    }

    /**
     * The top-level blocks where a package/published comparison is meaningful at all.
     *
     * Four reasons to skip one, and each is a `continue` rather than a `break` on purpose: the
     * app-owned `documents` registry is present in every consumer's file, so abandoning the walk
     * at the first skip would stop the comparison before it started.
     *
     * Each entry is the package block and the published block side by side, so a caller cannot
     * re-read one of them off the raw array and lose the guarantee that both are arrays.
     *
     * @param  array<array-key, mixed>  $package
     * @param  array<array-key, mixed>  $published
     * @return array<string, array{0: array<array-key, mixed>, 1: array<array-key, mixed>}>
     */
    private function comparableBlocks(array $package, array $published): array
    {
        $blocks = [];

        foreach ($package as $block => $value) {
            if (in_array($block, self::APP_OWNED, true)) {
                continue;
            }
            if (! array_key_exists($block, $published)) {
                continue;
            }
            if (! is_array($value)) {
                continue;
            }
            if (! is_array($published[$block])) {
                continue;
            }

            // The cast changes nothing observable, because PHP stores a numeric string key as an
            // int either way. It is there for the string keys the return type promises.
            $blocks[(string) $block] = [$value, $published[$block]];
        }

        return $blocks;
    }

    /**
     * Keys the published file carries that the package no longer defines.
     *
     * Keys only, never their values. The published file is read with `env()` evaluated, and this
     * command is built to run in a CI step, whose log is read more widely than the environment. A
     * key the package has renamed keeps its old name in the file, so a secret kept under it would
     * be printed in the clear.
     *
     * @param  array<array-key, mixed>  $package
     * @param  array<array-key, mixed>  $published
     * @return list<string>
     */
    private function staleKeys(array $package, array $published): array
    {
        $stale = [];

        foreach ($published as $block => $value) {
            if (in_array($block, self::APP_OWNED, true)) {
                continue;
            }

            // A scalar top-level entry (`default_locale`) is already a complete key — flattening
            // it would build `default_locale.default_locale`, which exists nowhere and would be
            // reported as stale on a perfectly synchronized file.
            if (! is_array($value) || array_is_list($value)) {
                if (! array_key_exists($block, $package)) {
                    // The cast changes nothing observable, for the reason given in comparableBlocks().
                    $stale[] = (string) $block;
                }

                continue;
            }

            foreach (array_keys($this->flatten($value, (string) $block)) as $key) {
                if (! $this->has($package, $key)) {
                    $stale[] = $key;
                }
            }
        }

        return $stale;
    }

    /**
     * Flatten to dotted keys, stopping at a list (a sequential array is one value the operator
     * chose — reporting `locales.3` as a missing key would be noise, not a finding).
     *
     * @param  array<array-key, mixed>  $values
     * @return array<string, string>
     */
    private function flatten(array $values, string $prefix): array
    {
        $flat = [];

        foreach ($values as $key => $value) {
            $dotted = "{$prefix}.{$key}";

            if (is_array($value) && $value !== [] && ! array_is_list($value)) {
                $flat += $this->flatten($value, $dotted);

                continue;
            }

            $flat[$dotted] = $this->describe($value);
        }

        return $flat;
    }

    /**
     * Does a dotted key exist in the array? Uses array_key_exists all the way down, never
     * isset(): a key explicitly set to null is declared, and treating it as absent would report
     * a deliberate null as drift.
     *
     * @param  array<array-key, mixed>  $values
     */
    private function has(array $values, string $key): bool
    {
        $cursor = $values;

        foreach (explode('.', $key) as $segment) {
            if (! is_array($cursor) || ! array_key_exists($segment, $cursor)) {
                return false;
            }

            $cursor = $cursor[$segment];
        }

        return true;
    }

    /** The bytes of key material a tamper key holds at most: decoded for `base64:`, else its length. */
    private function keyMaterialBytes(string $key): int
    {
        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);

            return $decoded === false ? 0 : strlen($decoded);
        }

        return strlen($key);
    }

    /**
     * @param  mixed  $value  a value of the config the doctor names, which a host may have set to any type
     */
    private function describe(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            $value === null => 'null',
            is_array($value) => '['.count($value).' items]',
            is_scalar($value) => (string) $value,
            default => get_debug_type($value),
        };
    }

    /** @return array<array-key, mixed> */
    private function load(string $path): array
    {
        $values = require $path;

        return is_array($values) ? $values : [];
    }
}
