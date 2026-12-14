<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Jobs;

use Closure;
use Illuminate\Auth\AuthManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Pushery\LegalConsent\Contracts\LegalTextTranslator;
use Pushery\LegalConsent\Enums\DraftRefusal;
use Pushery\LegalConsent\Exceptions\LegalDocumentTooLarge;
use Pushery\LegalConsent\Exceptions\LegalDocumentUnparsable;
use Pushery\LegalConsent\Exceptions\TranslationRefused;
use Pushery\LegalConsent\Exceptions\TranslatorNotConfigured;
use Pushery\LegalConsent\Models\LegalDraft;
use Pushery\LegalConsent\Support\LegalDraftSet;
use Pushery\LegalConsent\Support\LegalDraftWriter;
use Pushery\LegalConsent\Support\TenantContext;
use Throwable;

/**
 * A machine translation, off the request.
 *
 * ## Why this exists
 *
 * Called inline, the translator runs inside the request. A privacy notice renders to about 15 kB,
 * an ordinary length for one and a long time for a language model, and a translation that outlasts
 * the request's timeout ends it in a 500.
 *
 * ## The translator is a seam, so its duration is not this package's to know
 *
 * `LegalTextTranslator` is bound by the application. It might be a local dictionary answering in
 * microseconds or a model answering in minutes, and nothing here can tell which. That is exactly why
 * the fix is not a longer timeout: a limit this package chose would be wrong in both directions.
 *
 * ## Opt-in, like everything else here that needs infrastructure
 *
 * `legal-consent.translation.queue`. Off, `translate()` behaves exactly as it did — which keeps an
 * application without a queue worker working, and makes the default the behavior that needs nothing.
 * On, the action returns immediately and this job does the work.
 *
 * ## The marker is what lets a screen say anything at all
 *
 * A dispatched job is invisible to the page that dispatched it. The editor writes a cache marker
 * before dispatching and this job moves it on, so the screen can say something rather than guess.
 * It carries three states, and the third is the one that was missing:
 *
 *  - `true` — running. The editor keeps polling.
 *  - a failure record — it ended, and it did not end well. The editor reads it once, says so, and
 *    removes it. An empty marker can only mean "not running"; it cannot be a sentence, and a
 *    sentence is what this package promises instead of an error page.
 *  - absent — nothing to report. A finished translation is evidenced by the draft itself.
 *
 * A `finally` does not cover the case this job exists for. A worker killed at its timeout ends
 * inside a `SIGALRM` handler that calls `exit()`, so no `finally` in this file runs — and the marker
 * would stand for its full hour while the editor told the operator a translation was running that
 * died in the first minute. What still fires there is Laravel's own failure route, so the answer is
 * `failed()` rather than a block this code hopes to reach. The handler takes that route at the first
 * timeout only for a job that fails on its timeout, which is why {@see $failOnTimeout} is set: under
 * a worker started with `--tries=3`, a job without it would keep the marker standing through every
 * attempt. A process the operating system kills, an out-of-memory kill for one, runs nothing at all;
 * its job comes back when the reservation expires, and the attempt that finds it out of tries calls
 * `failed()`. `queue:restart` is not one of these cases: the worker reads the signal after the job.
 *
 * It is a hint, not a lock. Two operators translating the same draft at once is not a case this
 * prevents, and it never pretended to: `applyTranslation()` owns that question, and the one that
 * lands second wins there as it always did. A marker that claimed to be a lock would be the more
 * dangerous thing, because a cache that evicts it would then silently unlock.
 */
final class TranslateLegalDraft implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * A translation that outlasts the worker's timeout fails there, once, rather than being tried
     * again: the translator is the application's binding and may bill per call, and a text that did
     * not finish in time once is the operator's to send again, from a screen that says so.
     */
    public bool $failOnTimeout = true;

    public function __construct(
        private readonly string $key,
        private readonly string $locale,
        private readonly string $sourceLocale,
        private readonly ?string $actor = null,
        private readonly ?string $guard = null,
        private readonly ?string $tenant = null,
    ) {
        // The lane is set here, on the properties the dispatcher reads.
        //
        // Not `viaConnection()` / `viaQueue()`, which is the shape a queued notification or
        // listener uses and which nothing in `Illuminate\Bus` or `Illuminate\Queue` consults for a
        // job. Declared on a job they are never called, which looks like configuration and is a method nobody runs.
        //
        // Read from configuration rather than taken at the dispatch site, so an application states
        // its lane once instead of at every caller — and so no caller can state a different one.
        $this->connection = $this->lane('legal-consent.translation.connection');
        $this->queue = $this->lane('legal-consent.translation.queue_name');
    }

    /**
     * A configured lane name, or null for the default.
     *
     * An empty string counts as "not set", because that is what an env-backed key resolves to when
     * the variable exists and is blank — a far more common shape in a published config than a
     * literal null. Dispatching onto a connection named `''` is not the same as the default, and the
     * difference does not show up anywhere until a job goes missing.
     */
    private function lane(string $key): ?string
    {
        $value = Config::get($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * The cache key under which a translation of this draft reports itself as running.
     *
     * Per tenant, because a draft is: two tenants translating the same `(key, locale)` translate two
     * drafts, and one marker for both would tell the second that the first one's run is theirs. The
     * shared bucket keeps the key it always had.
     */
    public static function markerFor(string $key, string $locale, string $tenant = ''): string
    {
        return $tenant === ''
            ? "legal-consent:translating:{$key}:{$locale}"
            : "legal-consent:translating:{$tenant}:{$key}:{$locale}";
    }

    /**
     * The cache store the marker lives on: the one `legal-consent.cache.state_store` names, or the
     * default store while that is unset.
     *
     * Public because the editor writes and reads the marker too, and both have to use one store. A
     * marker the editor wrote on one store and the job forgot on another would keep Translate
     * disabled for an hour after the translation landed.
     */
    public static function markerStore(): ?string
    {
        $store = config('legal-consent.cache.state_store');

        return is_string($store) && $store !== '' ? $store : null;
    }

    /**
     * Record that a translation ended badly, for the screen to read once.
     *
     * A reason given here is shown as it is. An unexpected defect passes none: an internal exception
     * message on an admin screen says nothing to the person reading it and can carry more than it
     * should. A refusal the operator can act on is recorded through `markRefused()` instead.
     */
    public static function markFailed(string $key, string $locale, string $reason = '', string $tenant = ''): void
    {
        Cache::store(self::markerStore())->put(self::markerFor($key, $locale, $tenant), ['failed' => $reason], now()->addHour());
    }

    /**
     * Record a refusal the operator can act on, for the screen to read once.
     *
     * The record keeps the refusal's case and values rather than its message, an English sentence for
     * a log: the worker knows no reader, so the sentence is worded when a screen reads the record.
     */
    public static function markRefused(string $key, string $locale, TranslatorNotConfigured|LegalDocumentTooLarge|LegalDocumentUnparsable|TranslationRefused $refusal, string $tenant = ''): void
    {
        Cache::store(self::markerStore())->put(self::markerFor($key, $locale, $tenant), [
            'failed' => '',
            'refusal' => DraftRefusal::of($refusal)->value,
            'values' => DraftRefusal::valuesOf($refusal),
        ], now()->addHour());
    }

    /**
     * The failure reason if the last run left one, removing it as it reads.
     *
     * Null means no failure is recorded; an empty string means it failed without a sentence to pass
     * on. A refusal is worded here, in the language of the request that reads it, which is the
     * screen's. Read once, because a failure already spoken is not news on the next render — the TTL
     * is only there for the reader who never comes back.
     */
    public static function takeFailure(string $key, string $locale, string $tenant = ''): ?string
    {
        $marker = Cache::store(self::markerStore())->get(self::markerFor($key, $locale, $tenant));

        if (! is_array($marker) || ! array_key_exists('failed', $marker)) {
            return null;
        }

        Cache::store(self::markerStore())->forget(self::markerFor($key, $locale, $tenant));

        $recorded = $marker['refusal'] ?? null;
        $refusal = is_string($recorded) ? DraftRefusal::tryFrom($recorded) : null;

        if ($refusal instanceof DraftRefusal) {
            return (string) __($refusal->label(), self::recordedValues($marker['values'] ?? null));
        }

        return is_string($marker['failed']) ? $marker['failed'] : '';
    }

    /**
     * The values a refusal was recorded with, as its sentence takes them.
     *
     * @param  mixed  $values  the counts the draft recorded, as the JSON column decodes them
     * @return array<string, int>
     */
    private static function recordedValues(mixed $values): array
    {
        $recorded = [];

        foreach (is_array($values) ? $values : [] as $name => $value) {
            if (is_string($name) && is_int($value)) {
                $recorded[$name] = $value;
            }
        }

        return $recorded;
    }

    /**
     * Translate the draft in the tenant it was asked for in.
     *
     * A worker has nobody signed in, so a resolver that reads the signed-in user places every read
     * and write in the shared '' bucket: the source was looked up there, and a translation landed on
     * the operator's shared draft, set back to unreviewed, while the tenant got nothing. The tenant
     * travels with the job and is pinned around the whole run, as the sweeps pin a version's. A job
     * queued by a release that did not carry it runs as it did before.
     */
    public function handle(): void
    {
        // Read through `??`: a job serialized before the tenant was carried has no value for it, and
        // reading an uninitialized property throws.
        $tenant = $this->tenant ?? null;

        if ($tenant === null) {
            $this->translate('');

            return;
        }

        app(TenantContext::class)->forTenant($tenant, function () use ($tenant): void {
            $this->translate($tenant);
        });
    }

    private function translate(string $tenant): void
    {
        $source = LegalDraftSet::for($this->key)->draft($this->sourceLocale);

        if (! $source instanceof LegalDraft) {
            // The source went away between dispatch and execution. Nothing to translate — and the
            // screen is still waiting, so it is told the run ended rather than left to notice that
            // no text ever arrived. No sentence: the source may well have been discarded on purpose.
            self::markFailed($this->key, $this->locale, tenant: $tenant);

            return;
        }

        try {
            $translated = $this->asTheActor(
                fn (): string => app(LegalTextTranslator::class)->translate($source->body, $this->sourceLocale, $this->locale),
            );

            app(LegalDraftWriter::class)->applyTranslation($this->key, $this->locale, $translated, $source->content_hash, $this->actor);
        } catch (TranslatorNotConfigured|LegalDocumentTooLarge|LegalDocumentUnparsable|TranslationRefused $e) {
            // The refusals the inline path answers for, and they are not re-raised here for a
            // reason rather than out of tidiness: putting "your translator is not configured" in
            // `failed_jobs` is right for a defect and wrong for a state somebody can fix on the
            // screen they are already looking at. The refusal travels to that screen instead.
            self::markRefused($this->key, $this->locale, $e, $tenant);

            return;
        }

        // Only now, and not in a `finally`: a failure recorded above is the thing the screen has
        // left to read, and a forget here would wipe it. Anything else that throws leaves the marker
        // alone on purpose — the job is retried or it fails, and `failed()` is what answers then.
        Cache::store(self::markerStore())->forget(self::markerFor($this->key, $this->locale, $tenant));
    }

    /**
     * Run the translator as the person who asked for the translation.
     *
     * A worker has nobody signed in. A translator that bills or limits per user reads the acting
     * user the way it would on a request, and on a worker it read nobody: the translation ran
     * unattributed and past any per-user limit, and nothing reported it. So the job carries the
     * identifier and the guard the editor read them from, signs that user in on that guard for the
     * translator call alone, and puts the worker back the way it found it afterwards, because a
     * worker process outlives the job.
     *
     * A user who is gone by the time the worker runs is not an error: the translation runs as it
     * did before, unattributed, rather than being refused. A job queued by a release that did not
     * carry a guard yet runs the same way.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $call
     * @return mixed what `$call` returns, whatever its type
     *
     * @phpstan-return TResult
     */
    private function asTheActor(Closure $call): mixed
    {
        // A job serialized before the guard was carried has no value for it at all, and reading an
        // uninitialized property throws. `??` answers for both that and null, as isset() does.
        $guardName = $this->guard ?? null;

        if ($this->actor === null || $guardName === null) {
            return $call();
        }

        $auth = app(AuthManager::class);
        $provider = Config::get("auth.guards.{$guardName}.provider");
        $user = is_string($provider) ? $auth->createUserProvider($provider)?->retrieveById($this->actor) : null;

        if (! $user instanceof Authenticatable) {
            return $call();
        }

        $previousDefault = $auth->getDefaultDriver();
        $guard = $auth->guard($guardName);
        $previousUser = $guard->hasUser() ? $guard->user() : null;

        $guard->setUser($user);
        $auth->shouldUse($guardName);

        try {
            return $call();
        } finally {
            $auth->shouldUse($previousDefault);

            if ($previousUser instanceof Authenticatable) {
                $guard->setUser($previousUser);
            } elseif (method_exists($guard, 'forgetUser')) {
                $guard->forgetUser();
            }
        }
    }

    /**
     * The only return path a worker killed at its timeout still takes.
     *
     * `Worker::registerTimeoutHandler()` installs a `SIGALRM` handler that ends in `kill()`, which
     * calls `exit()` — the process stops inside the handler, so nothing in `handle()` runs to its
     * end, `finally` included. Laravel's failure route is what still fires, and it arrives here.
     *
     * Without it the marker stands for its full hour: the editor keeps polling and keeps telling the
     * operator that a translation is running, over a worker that died in the first minute. Nothing
     * is on the screen, nothing is in a log they read. The handler arrives here at the first timeout
     * because the job fails on its timeout ({@see $failOnTimeout}); a job killed by the operating
     * system arrives here once it comes back with no tries left.
     *
     * No reason travels with it. The throwable here describes a defect or a limit the worker hit;
     * either is for whoever reads `failed_jobs`, not for the person waiting on a text.
     */
    public function failed(?Throwable $throwable): void
    {
        self::markFailed($this->key, $this->locale, tenant: $this->tenant ?? '');
    }
}
