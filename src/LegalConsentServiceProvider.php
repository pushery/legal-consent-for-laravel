<?php

declare(strict_types=1);

namespace Pushery\LegalConsent;

use Composer\InstalledVersions;
use Illuminate\Auth\Events\Registered;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Foundation\CachesConfiguration;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Livewire\Livewire;
use Override;
use Pushery\LegalConsent\Console\CheckDriftCommand;
use Pushery\LegalConsent\Console\CloseObjectionWindowsCommand;
use Pushery\LegalConsent\Console\DescribeChangeCommand;
use Pushery\LegalConsent\Console\DispatchDueLegalNoticesCommand;
use Pushery\LegalConsent\Console\DoctorCommand;
use Pushery\LegalConsent\Console\DraftFromSourceCommand;
use Pushery\LegalConsent\Console\FlushDocumentCacheCommand;
use Pushery\LegalConsent\Console\PruneExpiredConsentRecordsCommand;
use Pushery\LegalConsent\Console\PublishDocumentCommand;
use Pushery\LegalConsent\Console\RenotifyVersionCommand;
use Pushery\LegalConsent\Console\RerenderCommand;
use Pushery\LegalConsent\Console\ReviewCommand;
use Pushery\LegalConsent\Console\StatusCommand;
use Pushery\LegalConsent\Console\VerifyDocumentsCommand;
use Pushery\LegalConsent\Console\VerifyLedgerCommand;
use Pushery\LegalConsent\Content\LegalHtmlSanitizer;
use Pushery\LegalConsent\Content\LegalSourceRenderer;
use Pushery\LegalConsent\Content\RenderPipeline;
use Pushery\LegalConsent\Content\SourceFactory;
use Pushery\LegalConsent\Contracts\ConsentManager;
use Pushery\LegalConsent\Contracts\LegalConsentMonitor;
use Pushery\LegalConsent\Contracts\LegalTextTranslator;
use Pushery\LegalConsent\Contracts\NamesLegalTexts;
use Pushery\LegalConsent\Contracts\ResolvesNoticeIdentity;
use Pushery\LegalConsent\Events\LegalDocumentPublished;
use Pushery\LegalConsent\Http\Middleware\EnsureLegalConsent;
use Pushery\LegalConsent\Listeners\FlushEnforceableCacheOnPublish;
use Pushery\LegalConsent\Listeners\RecordConsentOnRegistration;
use Pushery\LegalConsent\Listeners\ReopenVersionOnNoticeFailure;
use Pushery\LegalConsent\Listeners\WriteNoticeDeliveryProof;
use Pushery\LegalConsent\Livewire\ConsentSettings;
use Pushery\LegalConsent\Livewire\LegalTextEditor;
use Pushery\LegalConsent\Livewire\LegalTextManager;
use Pushery\LegalConsent\Livewire\ReConsentForm;
use Pushery\LegalConsent\Support\AffectedSubjectResolver;
use Pushery\LegalConsent\Support\ChangeItemsAuthor;
use Pushery\LegalConsent\Support\ChangeItemsFreezer;
use Pushery\LegalConsent\Support\ConcludingParty;
use Pushery\LegalConsent\Support\ConfigNoticeIdentity;
use Pushery\LegalConsent\Support\ConsentBanner;
use Pushery\LegalConsent\Support\ConsentGate;
use Pushery\LegalConsent\Support\DefaultConsentManager;
use Pushery\LegalConsent\Support\DocumentUrlResolver;
use Pushery\LegalConsent\Support\EnforceableDocumentCache;
use Pushery\LegalConsent\Support\IntegerSetting;
use Pushery\LegalConsent\Support\LanguageFallbackLoader;
use Pushery\LegalConsent\Support\LegalDocumentPublisher;
use Pushery\LegalConsent\Support\LegalDocumentReleaser;
use Pushery\LegalConsent\Support\LegalDriftChecker;
use Pushery\LegalConsent\Support\NullMonitor;
use Pushery\LegalConsent\Support\PublishedDocumentReader;
use Pushery\LegalConsent\Support\PublishedTitleNames;
use Pushery\LegalConsent\Support\RegistrationConsentRecorder;
use Pushery\LegalConsent\Support\RegistrationRules;
use Pushery\LegalConsent\Support\ReportedNotificationFailures;
use Pushery\LegalConsent\Support\TableLookup;
use Pushery\LegalConsent\Support\TenantContext;
use Pushery\LegalConsent\Support\UnavailableTranslator;
use Pushery\WireKit\WireKitServiceProvider;
use Throwable;

final class LegalConsentServiceProvider extends ServiceProvider
{
    /**
     * The sections of the config that are catalogs, as dotted paths from the config key: maps whose
     * keys the host chooses, one entry per plan, per document or per signing key. A key that a
     * published catalog leaves out was removed by the host rather than added by a later release, so
     * the merge takes a published catalog as it stands. A catalog the host never published arrives
     * whole from the default. A package lists such a section here, for example
     * 'legal-consent.plans'.
     *
     * @var list<string>
     */
    private const array CATALOG_SECTIONS = [];

    /**
     * Top-level config blocks a publishing host owns whole, never merged into.
     *
     * The test for this list is not "is it a map" — the merge already answers that — but whether
     * the block is a registry or a set of settings. A settings block has defaults, and a host who
     * customized part of it still wants a corrected default for the part they did not touch: that
     * is the entire reason the merge recurses. A registry has no defaults, because every entry is
     * a statement about what this application serves. There the shipped content is an example, the
     * config file says so at the block, and merging it back in states something on the host's
     * behalf that they deleted on purpose.
     *
     * `documents` is the registry, and the cost of getting it wrong is specific to what this
     * package is for: a resurrected `legal_basis: consent` entry is consent-gating, so it appears
     * in every surface that enumerates the registry and blocks sign-in as soon as it is published,
     * with nothing erroring on the way.
     *
     * Adding a key here is therefore a decision about ownership, not about merge convenience.
     *
     * A registry here is no catalog of CATALOG_SECTIONS. A catalog stays as the host published it,
     * while each entry the host keeps in a registry still takes the fields a later release adds.
     *
     * Public because a second reader needs the same answer: `legal-consent:doctor` reports keys the
     * published file does not name, and for a block on this list a missing key is the host's
     * statement rather than drift. A copy of the list there would be a second place to change and
     * a first place to forget, and the failure would be a false report in exactly the installations
     * that use the registry correctly.
     *
     * @var list<string>
     */
    public const array HOST_OWNED_REGISTRIES = ['documents'];

    /**
     * The lowest `pushery/wirekit` this package's WireKit views are built and tested against —
     * the same constraint `composer.json` pins for the dev dependency, held in lockstep by a
     * test that reads both.
     *
     * It is a floor for the automatic choice, not a requirement of the package: below it the
     * plain views are served instead. A Blade component tag compiles unconditionally, so serving
     * views that name a component the installed WireKit does not have turns a silent styling
     * problem into a hard exception — on the re-consent gate, at the moment a legal change lands.
     * That has happened once already (a banner rendered `<x-wirekit::countdown>`, which existed
     * only on WireKit's develop branch), which is why presence alone is not the test.
     *
     * Raised 2.26.0 -> 2.47.0 when the busy controls began to pass `:disable-on-loading="false"`
     * (first shipped in 2.47.0), 2.47.0 -> 2.49.0 when the release dialog began to close through
     * `close-on-confirm` (first shipped in 2.49.0) around `<x-wirekit::alert-dialog.confirm>` (2.41.0),
     * and 2.49.0 -> 2.56.0 when the document link of the consent sentence began to keep its new tab
     * quiet through `:announce-new-tab="false"` and the editor view stopped filtering the kit's own
     * write-out on load, which the kit no longer reports as input (both first shipped in 2.56.0).
     * The first-shipped versions were read off the tags themselves rather than from a changelog.
     * Raised 2.56.0 -> 2.67.0 when the development constraint moved to `^2.67.0`, and 2.67.0 -> 2.68.0
     * when it moved to `^2.68.0`: no older release has been installed to prove the views against since
     * then, and the floor names the oldest one. Raised 2.68.0 -> 2.70.0 when the two countdowns of the
     * consent banner began to stand still through `static`, so the banner no longer updates itself
     * beside the page a reader is reading (WCAG 2.2.2, first shipped in 2.70.0). Raised 2.70.0 -> 2.73.0 when the
     * development constraint moved to `^2.73.0`, 2.73.0 -> 2.74.0 when it moved to `^2.74.0`, 2.74.0 -> 2.74.1
     * when it moved to `^2.74.1`, 2.74.1 -> 2.75.0 when it moved to `^2.75.0`, and 2.75.0 -> 2.75.1 when it
     * moved to `^2.75.1`: no older release has been installed to prove the views against since then, and the
     * floor names the oldest one.
     *
     * A consumer below the floor therefore receives the plain views instead of the WireKit variant,
     * which is this constant working rather than failing: the alternative is a Blade tag compiling
     * against a component that is not there, or a dialog that does not close after its action.
     */
    public const string WIREKIT_MINIMUM = '2.75.1';

    /**
     * Whether the bundled migrations are registered automatically. Disable with
     * self::ignoreMigrations() to publish and manage them in the host app instead.
     *
     * It says nothing about whether the tables exist: with the migrations published and run by
     * the host app, they are present while this flag is false. Anything that needs to know
     * whether the tables are there asks {@see self::ledgerTablesExist()} instead.
     */
    public static bool $runsMigrations = true;

    public static function ignoreMigrations(): void
    {
        self::$runsMigrations = false;
    }

    #[Override]
    public function register(): void
    {
        $this->mergeConfigRecursivelyFrom(__DIR__.'/../config/legal-consent.php', 'legal-consent');

        // A regional locale reads this package's catalog of its language, `pt-BR` from `pt`, in this package's
        // namespace only. Registered here so it wraps the loader before the translator is built from it.
        $this->app->extend('translation.loader', static fn (Loader $loader): Loader => new LanguageFallbackLoader($loader, 'legal-consent'));

        $this->app->singleton(TenantContext::class, fn (): TenantContext => new TenantContext(
            $this->boolConfig('legal-consent.tenancy.enabled', false),
        ));

        $this->app->singleton(ConsentManager::class, fn (): DefaultConsentManager => new DefaultConsentManager(
            new ConsentGate,
            $this->defaultLocale(),
            new PublishedDocumentReader($this->defaultLocale()),
            // The registration checklist resolves against the same registry and age gate the rules
            // and the recorder use, so the displayed, validated and recorded sets cannot diverge.
            // That registry is the registration one: a document carrying
            // `ask_at_registration => false` leaves all three together or none of them.
            $this->registrationDocumentsConfig(),
            $this->boolConfig('legal-consent.age_gate.enabled', false),
            $this->intConfig('legal-consent.age_gate.threshold', 16),
            new DocumentUrlResolver,
            $this->nullableStringConfig('legal-consent.double_opt_in.confirm_within'),
        ));

        $this->app->bind(LegalConsentMonitor::class, NullMonitor::class);

        // Who is declaring a change (§ 126b BGB). The shipped resolver reads the static config
        // block; a multi-tenant application binds its own, because one global declarant names the
        // wrong legal person in every tenant but one.
        $this->app->bind(ResolvesNoticeIdentity::class, ConfigNoticeIdentity::class);

        // The package ships the seam and the human-review gate, never a provider: an app binds its
        // own implementation. Unbound, a Translate action fails loud rather than filing the
        // untranslated source as a translation.
        $this->app->bind(LegalTextTranslator::class, UnavailableTranslator::class);

        // What the admin screens call a document and a language. The default answers what the
        // package owns -- the published row's title -- and answers a language as its code, because
        // nothing here knows that `fr` is called French and `ext-intl` is not a requirement of this
        // package. An application with a language switcher binds its own and keeps the sentences.
        $this->app->bind(NamesLegalTexts::class, PublishedTitleNames::class);

        // scoped, not singleton: RegistrationRules memoizes its active-row lookups per request, so the
        // memo must be discarded between requests (a publish in a later request must be seen).
        $this->app->scoped(RegistrationRules::class, fn (): RegistrationRules => new RegistrationRules(
            $this->registrationDocumentsConfig(),
            $this->boolConfig('legal-consent.age_gate.enabled', false),
            $this->intConfig('legal-consent.age_gate.threshold', 16),
            // Same default locale the recorder resolves against — the two must agree on the
            // fallback, or the rules could require a version the ledger will not freeze.
            $this->defaultLocale(),
        ));

        $this->app->singleton(RegistrationConsentRecorder::class, fn (Application $app): RegistrationConsentRecorder => new RegistrationConsentRecorder(
            $app->make(ConsentManager::class),
            $this->registrationDocumentsConfig(),
            $this->defaultLocale(),
            // The literal, not RegistrationConsentRecorder::WITHOUT_FORM_FIELDS_WARN: an inline
            // default can be read out of the source and compared with the shipped config file, so
            // an application whose published config predates a key behaves like a fresh one, and
            // a class constant cannot be read that way.
            $this->stringConfig('legal-consent.registration.without_form_fields', 'warn'),
        ));

        // bind, not singleton. The factory holds nothing but the two config maps and the container
        // it resolves custom drivers through, so one instance per resolution costs nothing, and it
        // then carries the container that resolved it rather than the one this provider was handed
        // at boot. Under Octane those are different objects: the provider's is the base application,
        // the resolving one is the request's sandbox.
        $this->app->bind(SourceFactory::class, fn (Application $app): SourceFactory => new SourceFactory($app, $this->documentsConfig(), $this->sourcesConfig()));

        // The registry goes in so the pipeline can tell an `informational` page (which binds
        // nobody, and therefore has no acceptance sentence) from a document that does ask
        // something. Without it every key would default to `contract` and an Impressum would
        // freeze the default acceptance sentence into a column nothing can ever change.
        $this->app->singleton(RenderPipeline::class, fn (): RenderPipeline => new RenderPipeline(
            new LegalHtmlSanitizer,
            $this->markdownConfig(),
            documents: $this->documentsConfig(),
        ));

        $this->app->singleton(LegalSourceRenderer::class, fn (Application $app): LegalSourceRenderer => new LegalSourceRenderer(
            $app->make(SourceFactory::class),
            $app->make(RenderPipeline::class),
            $this->cacheStore(),
            $this->intConfig('legal-consent.cache.ttl', 86400),
            $this->stringConfig('legal-consent.cache.prefix', 'legal:doc'),
            $app->make(TenantContext::class),
        ));

        $this->app->singleton(ChangeItemsAuthor::class, fn (Application $app): ChangeItemsAuthor => new ChangeItemsAuthor($app->make(TenantContext::class)));

        $this->app->singleton(ChangeItemsFreezer::class, fn (): ChangeItemsFreezer => new ChangeItemsFreezer);

        $this->app->singleton(LegalDocumentPublisher::class, fn (Application $app): LegalDocumentPublisher => new LegalDocumentPublisher(
            $app->make(SourceFactory::class),
            $app->make(RenderPipeline::class),
            $this->documentsConfig(),
        ));

        $this->app->singleton(LegalDriftChecker::class, fn (Application $app): LegalDriftChecker => new LegalDriftChecker(
            $app->make(SourceFactory::class),
            $app->make(RenderPipeline::class),
        ));

        $this->app->singleton(ConsentBanner::class, fn (): ConsentBanner => new ConsentBanner(new ConsentGate, $this->defaultLocale()));

        // scoped, not singleton, for the same reason RegistrationRules is: the class memoizes its
        // lookups, so the memo has to be discarded between requests rather than outliving them.
        //
        // This one is a tidiness change rather than a correctness fix, and saying so is the point —
        // the memo is already capped at the store's own TTL, so a stale entry expires on its own
        // either way. What `scoped` buys is that the lifetime is stated by the binding instead of
        // being an internal detail a reader has to go and check, and that the two memoizing
        // bindings in this provider are declared the same way.
        $this->app->scoped(EnforceableDocumentCache::class, fn (Application $app): EnforceableDocumentCache => new EnforceableDocumentCache(
            $this->cacheStore(),
            $app->make(TenantContext::class),
            $this->intConfig('legal-consent.cache.enforceable_ttl', 60),
            $this->defaultLocale(),
        ));

        $this->app->singleton(LegalDocumentReleaser::class, fn (Application $app): LegalDocumentReleaser => new LegalDocumentReleaser(
            $app->make(LegalDocumentPublisher::class),
            $app->make(AffectedSubjectResolver::class),
        ));

        // One instance, because two parties share it: the listener below writes into it, and the
        // notice sweep reads from it. Laravel resolves a class listener from the container on every
        // event, so any other binding would hand each event a record nobody reads.
        $this->app->singleton(ReportedNotificationFailures::class);
    }

    public function boot(): void
    {
        $this->app->make(Router::class)->aliasMiddleware('legal.consent', EnsureLegalConsent::class);

        $this->loadViewsFrom(self::viewPaths(), 'legal-consent');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'legal-consent');
        $this->loadRoutesFrom(__DIR__.'/../routes/legal-consent.php');

        // Opt-in reactive UI: register the Livewire components only when Livewire is present,
        // so the core stays headless with no hard dependency.
        if (class_exists(Livewire::class)) {
            Livewire::component('legal-consent.consent-settings', ConsentSettings::class);
            Livewire::component('legal-consent.reconsent-form', ReConsentForm::class);
            Livewire::component('legal-consent.legal-text-manager', LegalTextManager::class);
            Livewire::component('legal-consent.legal-text-editor', LegalTextEditor::class);
        }

        if (self::$runsMigrations) {
            $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        }

        Event::listen(LegalDocumentPublished::class, FlushEnforceableCacheOnPublish::class);

        // The durable-medium proof follows the delivery, not the dispatch. The notice
        // notifications are queued, so the sweep only hands jobs to a worker; a row written there
        // would certify an enqueue, and `legal_notices` refuses every UPDATE, so it could never be
        // corrected afterwards. Registered unconditionally — whether a proof is owed at all is
        // `durable_medium.proof`, which the listener reads per event so a runtime change to it is
        // honored.
        Event::listen(NotificationSent::class, WriteNoticeDeliveryProof::class);
        Event::listen(NotificationFailed::class, ReopenVersionOnNoticeFailure::class);

        // Which exception a failed notice was reported with, so the sweep can carry on past a
        // refusal that surfaces inside its own run on a synchronous queue.
        Event::listen(NotificationFailed::class, ReportedNotificationFailures::class);

        if ((bool) config('legal-consent.registration.listen_to_registered_event', true)) {
            Event::listen(Registered::class, RecordConsentOnRegistration::class);
        }

        // A scheduled command that touches this package's tables cannot run where those tables do
        // not exist. The config flag beside each registration below answers whether the consumer
        // wants that sweep; the filter on each asks whether it can run here at all.
        //
        // The filter asks when the sweep is due, not when the scheduler is resolved. A process
        // resolves the scheduler once, often while the application boots, so a host that booted
        // before `migrate` read a schedule without the sweeps for as long as that process lived: a
        // long-running `schedule:work`, `schedule:list`, a test that reads the schedule. Registered
        // whatever the database holds, the schedule reads the same in every environment, and a
        // fresh install that has not migrated yet skips the sweeps until the tables are there.
        //
        // It asks whether the tables are present, not whether the migrations are registered: with
        // the migrations published and run by the host app, `ignoreMigrations()` has switched
        // registration off while the tables exist, and the three sweeps have to run there. They
        // carry the change notices owed under § 308 Nr. 5 lit. b BGB, the closing of every objection
        // window, and retention under Art. 5(1)(e) GDPR.
        //
        // It costs nothing on a web request: `callAfterResolving` fires only when something resolves
        // a Schedule, and the scheduler evaluates a filter only for a sweep that is due.
        // schedule-gate-ok: each entry carries ->when() on the presence of its tables, read when the entry is due
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $tablesExist = fn (): bool => $this->ledgerTablesExist();

            if ((bool) config('legal-consent.schedule.dispatch_notices', true)) {
                // With `--isolated` on every sweep, so a run started by hand with it and the scheduled
                // one take the same lock: the scheduler's overlap lock is named after the schedule
                // entry, and a hand-started run never takes it.
                $schedule->command('legal-consent:dispatch-notices', ['--isolated'])
                    ->hourlyAt($this->hourlyMinute())
                    ->when($tablesExist)
                    // The overlap lock expires after 55 minutes, inside the hour, rather than after
                    // the 24h default. The expiry only matters when a run dies holding the lock or
                    // outlives it. From laravel/framework 13.2 the scheduler releases the lock
                    // itself when a foreground run is stopped by SIGTERM, SIGINT or SIGQUIT and
                    // `pcntl` is loaded; a SIGKILL, an OOM or a lost host it cannot see. On 13.0
                    // and 13.1, which this package supports as well, no stopped run releases the
                    // lock. A dead run must not cost the next hourly sweep as well, so the lock is
                    // gone before that sweep is due. A run longer than 55 minutes is overtaken by
                    // one that resumes: it skips subjects that carry a proof row for the version or
                    // whose notice is still on its way.
                    ->withoutOverlapping(DispatchDueLegalNoticesCommand::LOCK_MINUTES)
                    ->onOneServer();
            }

            if ((bool) config('legal-consent.schedule.close_objection_windows', true)) {
                $schedule->command('legal-consent:close-objection-windows', ['--isolated'])
                    ->hourlyAt($this->hourlyMinute())
                    ->when($tablesExist)
                    // 55 minutes, for the reason given at dispatch-notices above. A run that
                    // overtakes a long one deems nobody twice: a subject who already holds the
                    // version is refused.
                    ->withoutOverlapping(CloseObjectionWindowsCommand::LOCK_MINUTES)
                    ->onOneServer();
            }

            // Opt-IN, unlike its two siblings: this sweep deletes. An app upgrading into this
            // version must not silently start erasing records it has been accumulating — that
            // decision belongs to the consumer, once, deliberately. Daily is enough for a
            // period measured in years, and it keeps the nightly window small.
            if ((bool) config('legal-consent.schedule.prune', false)) {
                $schedule->command('legal-consent:prune', ['--isolated'])
                    ->daily()
                    ->when($tablesExist)
                    // Capped like its two siblings, and here the bare default is worse than
                    // anywhere else: 1440 minutes is exactly the interval `daily()` repeats on,
                    // so a run that dies holding the lock (a SIGKILL or an OOM, and below
                    // laravel/framework 13.2 any signal, see dispatch-notices above) holds it right
                    // up to the next due moment and can swallow a whole day's sweep. Laravel logs
                    // nothing when it skips an overlapping run; it dispatches ScheduledTaskSkipped,
                    // so an application that listens for that event sees the skipped sweep at once,
                    // and one that does not sees a missing heartbeat.
                    ->withoutOverlapping(PruneExpiredConsentRecordsCommand::LOCK_MINUTES)
                    ->onOneServer();
            }
        });

        // Without this, `optimize:clear` leaves the rendered documents behind — for up to
        // `cache.ttl` seconds, 86 400 by default. The operator runs the command whose whole job is
        // making a stale cache go away, and keeps being served the old legal text. It only bites
        // where the consumer configured `legal-consent.cache.store`, which is exactly the
        // installation that cares about its cache.
        //
        // `clear` only, no `optimize`: there is nothing to warm here. The rendered set is built on
        // demand and invalidated by a publish, so an eager pass would populate a cache from a
        // process that is not serving anyone.
        //
        // It is a method to call, not one to override: `ServiceProvider::optimizes()` registers
        // into two static maps, and declaring it as a return-an-array hook reads plausible and is
        // silently inert.
        $this->optimizes(clear: 'legal-consent:cache-flush', key: 'legal-consent');

        if ($this->app->runningInConsole()) {
            $this->registerPublishing();

            $this->commands([
                FlushDocumentCacheCommand::class,
                PublishDocumentCommand::class,
                DraftFromSourceCommand::class,
                CheckDriftCommand::class,
                RerenderCommand::class,
                DispatchDueLegalNoticesCommand::class,
                RenotifyVersionCommand::class,
                DescribeChangeCommand::class,
                CloseObjectionWindowsCommand::class,
                PruneExpiredConsentRecordsCommand::class,
                VerifyDocumentsCommand::class,
                VerifyLedgerCommand::class,
                DoctorCommand::class,
                StatusCommand::class,
                ReviewCommand::class,
            ]);
        }
    }

    /**
     * The view paths this package registers under the `legal-consent` namespace, in lookup order.
     *
     * A single path for the plain set; two for the WireKit set, the WireKit directory first. The
     * finder returns the first hint that has the file, so the WireKit variant wins for every view
     * it carries and everything else (the mail shell, its theme) falls through to the plain
     * directory — which is why this is a path list rather than a swap.
     *
     * A view the consumer published into `resources/views/vendor/legal-consent` is still checked
     * before either of these: `loadViewsFrom()` registers the host's vendor path first, so
     * publishing keeps overriding both sets exactly as it did.
     *
     * @return string|list<string>
     */
    public static function viewPaths(): string|array
    {
        $views = __DIR__.'/../resources/views';

        return self::usesWireKitViews() ? [$views.'/wirekit', $views] : $views;
    }

    /**
     * Whether the WireKit-native view set is the one to serve.
     *
     * `plain` and `wirekit` pin the answer. `auto` — the default, and anything unrecognized, which
     * `legal-consent:doctor` reports separately rather than letting a typo decide silently — asks
     * whether a WireKit at or above {@see WIREKIT_MINIMUM} is installed.
     */
    public static function usesWireKitViews(): bool
    {
        $variant = config('legal-consent.ui.variant', 'auto');

        return match ($variant) {
            'wirekit' => true,
            'plain' => false,
            default => self::wireKitMeetsMinimum(),
        };
    }

    /**
     * Whether the installed `pushery/wirekit` is present and new enough to render the bundled
     * WireKit views.
     *
     * The class check comes first because it is the only one that works when the package was
     * placed on the autoloader by something other than Composer. A branch checkout counts as
     * satisfied when its line reaches the floor; wireKitVersionSatisfies() says how a branch is read.
     */
    public static function wireKitMeetsMinimum(): bool
    {
        return class_exists(WireKitServiceProvider::class)
            && self::wireKitVersionSatisfies(self::installedWireKitVersion());
    }

    /**
     * Whether a version string clears the floor — the decision, separated from where the string
     * came from.
     *
     * Separated so the answer for an older WireKit comes from the same decision as every other,
     * since getting it wrong hands a consumer a hard exception on the re-consent gate.
     *
     * A branch checkout is read the way Composer orders it. A named branch, reported as `dev-…`, has
     * no number to compare and counts as satisfied, as does no answer at all: somebody developing
     * against a branch has chosen it, and refusing them the themed views on a string comparison with
     * no meaning would be arbitrary. A branch named like a version, reported as `2.x-dev` or
     * `2.55.x-dev`, sits above every release of its line, so its `x` is compared as the highest
     * number there is: `2.x-dev` clears a 2.56.0 floor and `2.55.x-dev` does not.
     */
    public static function wireKitVersionSatisfies(?string $version): bool
    {
        if (! is_string($version) || str_starts_with($version, 'dev-')) {
            return true;
        }

        $release = (string) preg_replace('/\.x-dev$/D', '.'.PHP_INT_MAX, ltrim($version, 'vV'));

        return version_compare($release, self::WIREKIT_MINIMUM, '>=');
    }

    /**
     * What Composer says is installed, or null when it cannot say — including the case where the
     * class was put on the autoloader by something other than Composer.
     */
    private static function installedWireKitVersion(): ?string
    {
        return class_exists(InstalledVersions::class) && InstalledVersions::isInstalled('pushery/wirekit')
            ? InstalledVersions::getPrettyVersion('pushery/wirekit')
            : null;
    }

    /**
     * Are the tables the scheduled sweeps read actually here?
     *
     * The three commands touch `legal_documents`, `legal_consents` and `legal_notices`, and all
     * three are asked: a partial publish is a real state (the migrations ship as separate files and
     * a host that manages them itself can run a subset), and a sweep against two of three tables
     * fails exactly as loudly as one against none.
     *
     * An unreachable database lets the sweep run, and that direction is chosen rather than
     * defaulted to. A connection that cannot be opened is not a consumer who declined the tables —
     * it is an outage. Running means the command fails loudly for as long as it lasts; skipping
     * means three legally owed sweeps disappear silently and come back only when somebody notices.
     * A loud failure during an outage is the cheaper of the two, and it is the one an operator can
     * see.
     */
    private function ledgerTablesExist(): bool
    {
        try {
            foreach (['legal_documents', 'legal_consents', 'legal_notices'] as $table) {
                if (! TableLookup::exists($table)) {
                    return false;
                }
            }
        } catch (Throwable) {
            return true;
        }

        return true;
    }

    /**
     * Every host path below is resolved through `$this->app`, never through the global
     * `config_path()` / `database_path()` / `resource_path()` / `lang_path()` helpers.
     *
     * Not a dependency argument — the manifest requires `laravel/framework`, so those helpers are
     * present. It is that a path a provider publishes to is the application's, and asking the
     * application instance for it is the honest way to say so: the methods live on
     * Illuminate\Contracts\Foundation\Application, the type `$this->app` already has, and the
     * value follows an application that has moved its config or lang directory. The global helpers
     * read the same container and add a layer that hides where the answer came from.
     */
    private function registerPublishing(): void
    {
        // Each standard group carries the umbrella tag `legal-consent` as well, so
        // `vendor:publish --tag=legal-consent` publishes the whole normal set in one go while each
        // group stays individually addressable. The umbrella deliberately excludes the opt-in
        // migrations below (one drops a column, one backfills) and the WireKit view variant (it
        // maps onto the plain stubs' own destinations, and needs --force to actually replace them).
        $this->publishes([
            __DIR__.'/../config/legal-consent.php' => $this->app->configPath('legal-consent.php'),
        ], ['legal-consent', 'legal-consent-config']);

        // publishes(), not publishesMigrations().
        //
        // publishesMigrations() makes vendor:publish rewrite each filename's date prefix to a
        // fresh timestamp, and neither half of the argument for it holds here:
        //
        //  - These files are named 0001_01_01_000001 upwards, which sorts after a fresh Laravel
        //    application's 0001_01_01_000000_create_users_table, not before it. There is no
        //    interleaving to fix, and no shipped migration touches an app-owned table anyway.
        //  - It would break the opt-in pair below. Rewriting only this set, while those keep their
        //    literal names, moves 0001_01_01_000004_backfill in front of the rewritten
        //    create_legal_consents_table, so `migrate` would abort on the very table the backfill
        //    writes into.
        //
        // A second reason to leave it alone, independent of the first: the publish command tests
        // whether a file already exists under its original name and renames only afterwards, so a
        // re-publish never recognizes the copy it wrote last time and lays down a duplicate of
        // every migration under a fresh timestamp — and the upgrade guide at
        // https://github.com/pushery/legal-consent-for-laravel/blob/main/UPGRADE.md tells
        // consumers to re-publish after an upgrade. The URL is absolute because that file is
        // export-ignored from the Composer dist: a reader in `vendor/` has no local copy.
        // File by file, not the directory. `vendor:publish` enumerates a published directory
        // recursively (VendorPublishCommand::moveManagedFiles walks `listContents('from://', true)`),
        // so publishing `database/migrations` also copied `database/migrations/optional/` — the two
        // opt-in migrations the comment above says the umbrella excludes, one of which drops a
        // column from the host `users` table. They land inert, because the migrator globs
        // `*_*.php` non-recursively, and then duplicate the moment the consumer publishes
        // `legal-consent-backfill` deliberately. A flat map publishes exactly what is auto-loaded.
        $this->publishes($this->autoloadedMigrations(), ['legal-consent', 'legal-consent-migrations']);

        // The opt-in groups live on their own provider, and moving them there is the fix rather
        // than a tidy-up. `publishes()` merges into `static::$publishes[static::class]` whatever
        // tag it is given, so `vendor:publish --provider="…\LegalConsentServiceProvider"` — an
        // interactive choice of its own, and the obvious thing to type — published the three
        // groups the tag design deliberately withholds, one of which drops columns from the host
        // `users` table. Tags are global and keep working exactly as documented.
        $this->app->register(LegalConsentOptInPublishing::class);

        $this->publishes([
            __DIR__.'/../resources/views' => $this->app->resourcePath('views/vendor/legal-consent'),
        ], ['legal-consent', 'legal-consent-views']);

        $this->publishes([
            __DIR__.'/../lang' => $this->app->langPath('vendor/legal-consent'),
        ], ['legal-consent', 'legal-consent-lang']);

        // The wording dialog's Alpine component, and it is published rather than bundled.
        //
        // WireKit ships a prebuilt bundle so that a consumer needs no bundler at all; a package that
        // demanded one in order to use an optional feature would take that away. A served file is
        // also what a strict Content-Security-Policy expects — `script-src 'self'` covers it, and an
        // inline script would be exactly what such a policy exists to refuse.
        //
        // Under the umbrella tag as well, so a consumer who takes everything is not left with a
        // dialog whose component is missing. It registers itself on `alpine:init`, so loading it is
        // one script tag and no configuration.
        $this->publishes([
            __DIR__.'/../resources/js' => $this->app->publicPath('vendor/legal-consent'),
        ], ['legal-consent', 'legal-consent-assets']);

        // The change-notice mail shell and its theme, separately publishable: a consumer who wants
        // to brand the notice takes these two and nothing else. Both are inside resources/views,
        // so the umbrella view tag already carries them — this tag exists so the mail can be taken
        // over without copying the consent screens as well.
        $this->publishes([
            __DIR__.'/../resources/views/mail' => $this->app->resourcePath('views/vendor/legal-consent/mail'),
        ], 'legal-consent-mail');
    }

    /**
     * The migrations this package loads itself, mapped one by one onto the host's migration
     * directory — the same set `loadMigrationsFrom()` registers, and nothing under `optional/`.
     *
     * @return array<string, string>
     */
    private function autoloadedMigrations(): array
    {
        $map = [];

        // Non-recursive, exactly like Illuminate's Migrator: `glob($path.'/*_*.php')`. What the
        // migrator runs and what the publish copies are then the same set by construction rather
        // than by two lists agreeing.
        foreach (glob(__DIR__.'/../database/migrations/*_*.php') ?: [] as $migration) {
            $map[$migration] = $this->app->databasePath('migrations/'.basename($migration));
        }

        return $map;
    }

    /**
     * The configured document registry, defensively normalized.
     *
     * @return array<string, array<string, mixed>>
     */
    private function documentsConfig(): array
    {
        $documents = config('legal-consent.documents', []);

        if (! is_array($documents)) {
            return [];
        }

        $normalized = [];

        foreach ($documents as $key => $config) {
            // Decided by the value, as {@see \Pushery\LegalConsent\Support\DocumentMatrix::keys()}
            // decides it. A document whose key looks like a number, `'2025' => [...]`, is an int
            // once PHP holds it as an array key and is still a document with a definition; an entry
            // of a config written as a list is a bare name. Every reader that walks these keys
            // casts them back to the string they were.
            if (is_array($config)) {
                /** @var array<string, mixed> $config */
                $normalized[(string) $key] = $config;
            }
        }

        return $normalized;
    }

    /**
     * The subset of the registry the registration form covers.
     *
     * A document may be published, rendered and enforceable without belonging on a sign-up form.
     * Setting `ask_at_registration => false` removes it from all three sides at once — the rules,
     * the checklist and the recorder — because they are only honest while they resolve the same
     * set: a form that never showed a control must not validate one, and above all must not write
     * a ledger row claiming an acceptance nobody was asked for.
     *
     * It does not make the document optional. A mandatory one still gates, so a subject meets it at
     * the re-consent screen instead of at sign-up. This moves when it is asked, not whether.
     *
     * A publication duty that binds nobody — an Impressum (§ 5 DDG), a cookie policy — wants
     * `legal_basis => 'informational'` instead, which takes it out of the gate as well.
     *
     * A document another model concludes (`concluded_by`, see {@see ConcludingParty}) leaves all
     * three as well, and for a different reason: the person registering is not a party to it, so
     * there is nothing to ask them, now or later.
     *
     * @return array<string, array<string, mixed>>
     */
    private function registrationDocumentsConfig(): array
    {
        return array_filter(
            $this->documentsConfig(),
            static fn (array $config): bool => ($config['ask_at_registration'] ?? true) !== false
                && ! ConcludingParty::names($config['concluded_by'] ?? null),
        );
    }

    private function defaultLocale(): string
    {
        return $this->stringConfig('legal-consent.default_locale', 'de');
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function sourcesConfig(): array
    {
        $sources = config('legal-consent.sources', []);

        if (! is_array($sources)) {
            return [];
        }

        $normalized = [];

        foreach ($sources as $key => $config) {
            if (is_string($key) && is_array($config)) {
                /** @var array<string, mixed> $config */
                $normalized[$key] = $config;
            }
        }

        return $normalized;
    }

    /**
     * @return array<string, mixed>
     */
    private function markdownConfig(): array
    {
        $markdown = config('legal-consent.markdown', []);

        if (! is_array($markdown)) {
            return [];
        }

        $normalized = [];

        foreach ($markdown as $key => $value) {
            if (is_string($key)) {
                $normalized[$key] = $value;
            }
        }

        return $normalized;
    }

    private function cacheStore(): CacheRepository
    {
        $store = config('legal-consent.cache.store');

        return Cache::store(is_string($store) ? $store : null);
    }

    private function intConfig(string $key, int $default): int
    {
        return IntegerSetting::from(config($key, $default)) ?? $default;
    }

    /**
     * A config value that is meaningfully absent rather than defaulted — an unset confirmation
     * window means "no window", which is not the same statement as any string.
     */
    private function nullableStringConfig(string $key): ?string
    {
        $value = config($key);

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    private function stringConfig(string $key, string $default): string
    {
        $value = config($key, $default);

        return is_string($value) ? $value : $default;
    }

    private function boolConfig(string $key, bool $default): bool
    {
        return filter_var(config($key, $default), FILTER_VALIDATE_BOOL);
    }

    /**
     * Merge the shipped config under a published one, descending into maps.
     *
     * Laravel's `mergeConfigFrom()` is a flat `array_merge`, so it asks one question per top-level
     * key: is it already there? A host that ran `vendor:publish` has every top-level key, so a key
     * this package adds inside one of those blocks in a later release never reaches them. Their
     * block wins whole, the new setting reads as null, and nothing errors or logs. A corrected
     * security default never takes effect for exactly the hosts that customized that area.
     *
     * Recursing is not enough on its own — a list is a value, never a structure. The trap next
     * door is `array_replace_recursive()`, which the framework's own `replaceConfigRecursivelyFrom()`
     * uses: it merges lists by index. A host narrowing this package's shipped
     * `routes.api_middleware` to a single entry would get the removed ones back. On a middleware
     * allowlist that is a security regression rather than a merge. So recursion stops at any list
     * on either side, and what the host wrote stands.
     *
     * `array_is_list([])` is true, which is the behavior you want: an empty array is a host saying
     * "none", and descending into it could only re-introduce what it emptied.
     *
     * And a list is not the only thing a host owns whole. `documents` is a map of maps, so the
     * list rule cannot see it — and it is a registry rather than a settings block: it is the list
     * of what this application serves, not a set of knobs with defaults. Recursing into it
     * resurrects a document the host deleted on purpose, and on a consent package that is not a
     * merge artifact: a `legal_basis: consent` entry appears in every surface that enumerates the
     * registry and can gate sign-in the moment it is published.
     *
     * So that block keeps the flat merge: a recursive merge would re-ask every user for consent to
     * a document nobody meant to serve, which is a worse failure than a missing default.
     * {@see HOST_OWNED_REGISTRIES}.
     *
     * Recursion stops at a catalog as well, a section named in CATALOG_SECTIONS. Its keys are the
     * host's, so a key missing from the published catalog is one the host removed, and laying the
     * default under it would hand that entry back.
     *
     * The early return bounds what this can rescue. A cached configuration was merged when it was
     * built: `config:cache` boots a fresh application without the cache, so this method runs there,
     * and the result is what gets cached. A boot that reads the cache skips the merge, so after a
     * package upgrade without a fresh `config:cache` the keys the new release adds are absent until
     * the cache is rebuilt. That is why a read site for a nested key needs a fallback that agrees
     * with the shipped default. The two are halves of one guarantee.
     */
    private function mergeConfigRecursivelyFrom(string $path, string $key): void
    {
        if ($this->app instanceof CachesConfiguration && $this->app->configurationIsCached()) {
            return;
        }

        $shipped = require $path;

        $repository = $this->app->make(ConfigRepository::class);
        $existing = $repository->get($key);

        // Neither side is provably string-keyed: a config array is just an array. The recursion
        // below is written for that -- it asks whether a value is a list, never whether a key is
        // a string.
        $repository->set($key, $this->mergeConfigSections(
            is_array($shipped) ? $shipped : [],
            is_array($existing) ? $existing : [],
            $key.'.',
            self::CATALOG_SECTIONS,
            array_map(static fn (string $registry): string => $key.'.'.$registry, self::HOST_OWNED_REGISTRIES),
        ));
    }

    /**
     * @param  array<array-key, mixed>  $shipped
     * @param  array<array-key, mixed>  $published
     * @param  string  $path  the dotted path of the two maps, so a catalog is recognized at any depth
     * @param  list<string>  $catalogs  the dotted paths of the catalogs, which the merge takes as published
     * @param  list<string>  $registries  the dotted paths of the registries the host owns whole, whose entries still merge
     * @return array<array-key, mixed>
     */
    private function mergeConfigSections(array $shipped, array $published, string $path = '', array $catalogs = [], array $registries = []): array
    {
        foreach ($shipped as $key => $value) {
            if (! array_key_exists($key, $published)) {
                $published[$key] = $value;

                continue;
            }

            // A registry the host declared: their KEY SET wins, and the merge still descends into
            // each entry they named. The two halves answer different questions, and only taking
            // both preserves what the recursion is for.
            //
            // The key set is the fix: an entry the host did not name is one they do not serve, and
            // adding it back states something on their behalf.
            //
            // Descending into the entries they did name is the half that is easy to drop, and
            // dropping it would be a quiet second defect: a field this package adds to a document
            // in a later release — a retention window, a new source — would stop reaching exactly
            // the hosts who published the block, which is the failure the recursion exists to end.
            // Flattening the registry entirely restores the pre-0.34.0 behavior and is therefore
            // not a regression, but it is not the best available answer either.
            //
            // Checked by the full dotted path rather than by name, so `documents` nested somewhere
            // else still merges normally. A name-anywhere rule would be a different, wider promise
            // than the one being made.
            if (in_array($path.$key, $registries, true)) {
                $published[$key] = $this->mergeRegistryEntries(
                    is_array($value) ? $value : [],
                    is_array($published[$key]) ? $published[$key] : [],
                );

                continue;
            }

            // Recurse only where both sides are maps and the section is no catalog. If either is a
            // list, or the published value is a scalar or an explicit null, what the host wrote
            // stands. An explicit null is a value like any other here, which keeps "write => null
            // to switch this off" working exactly as a shipped config file describes it.
            if (is_array($value) && is_array($published[$key]) && ! array_is_list($value) && ! array_is_list($published[$key]) && ! in_array($path.$key, $catalogs, true)) {
                $published[$key] = $this->mergeConfigSections($value, $published[$key], $path.$key.'.', $catalogs, $registries);
            }
        }

        return $published;
    }

    /**
     * Merge shipped entries into the ones a registry's owner named, and into no others.
     *
     * The host's keys are the whole set — this never adds one. Within a key they both have, the
     * ordinary section merge runs, so a field added to a shipped document in a later release still
     * reaches a host who published that document.
     *
     * A shipped entry the host renamed is a key they do not have, and there is no way to
     * tell that apart from one they removed. That is a property of the data rather than a gap here:
     * the config file says every shipped key is an example to rename freely, so a rename is a
     * removal plus an addition, and the addition is theirs.
     *
     * @param  array<array-key, mixed>  $shipped
     * @param  array<array-key, mixed>  $published
     * @return array<array-key, mixed>
     */
    private function mergeRegistryEntries(array $shipped, array $published): array
    {
        foreach ($published as $entry => $definition) {
            $default = $shipped[$entry] ?? null;

            if (! is_array($default) || ! is_array($definition) || array_is_list($default) || array_is_list($definition)) {
                continue;
            }

            $published[$entry] = $this->mergeConfigSections($default, $definition);
        }

        return $published;
    }

    /**
     * The minute of the hour both hourly sweeps run at, `legal-consent.schedule.minute`, and 23 where a
     * published config predates the key. Minute 0 is when every task of a host that runs each minute or
     * every five, ten or fifteen minutes is due as well, and each due task starts a process of its own.
     * A value that is no whole number from 0 to 59 stops the scheduler with the name of the key rather
     * than run both sweeps at a minute nobody chose.
     *
     * @return int<0, 59>
     *
     * @throws InvalidArgumentException when the value is no minute of an hour
     */
    private function hourlyMinute(): int
    {
        $minute = config('legal-consent.schedule.minute', 23);

        if (! is_int($minute) || $minute < 0 || $minute > 59) {
            throw new InvalidArgumentException(sprintf(
                'legal-consent.schedule.minute is %s, which is no minute of an hour. Set a whole number from 0 to 59, or leave the key out for the minute the package ships, 23.',
                match (true) {
                    is_string($minute) => '"'.$minute.'"',
                    is_int($minute), is_float($minute) => (string) $minute,
                    default => get_debug_type($minute),
                },
            ));
        }

        return $minute;
    }
}
