<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Support;

use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Pushery\LegalConsent\Exceptions\TenantIdTooLong;
use Pushery\LegalConsent\Exceptions\UnresolvableTenant;
use Stringable;

/**
 * Optional multi-tenancy (config `tenancy`). When enabled, legal documents and consents
 * are scoped to a tenant: the consuming app registers a resolver that returns the current
 * tenant id, and the package stamps + filters every document/consent by it.
 *
 * Register the resolver in a service provider's boot():
 *
 *     app(TenantContext::class)->resolveUsing(fn () => auth()->user()?->tenant_id);
 *
 * `current()` returns '' when tenancy is off, when no resolver is set, or when the resolver
 * yields nothing (a system/console context) — '' is the shared-tenant bucket, so an app that
 * never enables tenancy behaves exactly as before (every row shares '').
 *
 * A resolver answers with an int or a string. A backed enum counts as its value and a Stringable,
 * such as a UUID object, as its string. Any other answer, a model among them, is refused with
 * {@see UnresolvableTenant}: read as no tenant, it would put every tenant into the shared bucket.
 *
 * A resolver that reads the signed-in user also yields nothing for a guest, and a registration is
 * made by one: the new account is not signed in while its consents are recorded. Those rows would
 * land in '' and the account's own tenant would never see them. Tell the package how to find a
 * subject's tenant for that case, or resolve the tenant from the request (a domain, a route
 * parameter) so a guest has one too:
 *
 *     app(TenantContext::class)->resolveSubjectUsing(fn (Model $user) => $user->tenant_id);
 *
 * The tenant column is fixed at `tenant_id`. It was briefly configurable, which it never could
 * be: every migration declares the column literally, so pointing the option anywhere else only
 * produced a "column not found" on the first read. An advertised option that can only break is
 * worse than no option.
 *
 * An application that binds each transaction to its tenant in the database, with a row level
 * security policy on `tenant_id` for example, registers a frame for the one piece of work that
 * reaches a subject's rows in every tenant, their erasure:
 *
 *     app(TenantContext::class)->acrossTenantsUsing(function (Closure $work): mixed {
 *         // step out of the binding to the request's tenant, run the work, step back in
 *     });
 */
final class TenantContext
{
    /** The tenant column, as every migration declares it. */
    public const string COLUMN = 'tenant_id';

    /** @var (Closure(): mixed)|null */
    private ?Closure $resolver = null;

    /** @var (Closure(Model): mixed)|null */
    private ?Closure $subjectResolver = null;

    /** @var (Closure(Closure(): mixed): mixed)|null */
    private ?Closure $acrossTenantsFrame = null;

    public function __construct(
        private readonly bool $enabled = false,
    ) {}

    public function enabled(): bool
    {
        return $this->enabled;
    }

    /**
     * @param  Closure(): mixed  $resolver
     */
    public function resolveUsing(Closure $resolver): void
    {
        $this->resolver = $resolver;
    }

    /**
     * How to tell the tenant a subject belongs to, for what is written on its behalf while nobody
     * is signed in: the registration.
     *
     * @param  Closure(Model): mixed  $resolver
     */
    public function resolveSubjectUsing(Closure $resolver): void
    {
        $this->subjectResolver = $resolver;
    }

    /**
     * The tenant $subject belongs to, or '' when tenancy is off, no subject resolver is set, or it
     * yields nothing.
     */
    public function tenantOf(Model $subject): string
    {
        if (! $this->enabled || ! $this->subjectResolver instanceof Closure) {
            return '';
        }

        return $this->idFrom(($this->subjectResolver)($subject), 'resolveSubjectUsing');
    }

    /**
     * The current tenant id as a string, or '' for the shared bucket.
     */
    public function current(): string
    {
        if (! $this->enabled || ! $this->resolver instanceof Closure) {
            return '';
        }

        return $this->idFrom(($this->resolver)(), 'resolveUsing');
    }

    /**
     * A resolver's answer as a tenant id, with null as the shared bucket.
     *
     * A model is refused although PHP counts it as Stringable: its string form is its JSON, which
     * changes whenever one of its attributes does, so it would move the tenant's rows each time.
     *
     * @param  mixed  $tenant  what the host's tenant resolver answered, which may be any value
     */
    private function idFrom(mixed $tenant, string $resolver): string
    {
        if ($tenant === null || is_int($tenant) || is_string($tenant)) {
            return $this->fitting((string) $tenant, $resolver);
        }

        if ($tenant instanceof BackedEnum) {
            return $this->fitting((string) $tenant->value, $resolver);
        }

        if ($tenant instanceof Stringable && ! $tenant instanceof Model) {
            return $this->fitting((string) $tenant, $resolver);
        }

        throw UnresolvableTenant::from($tenant, $resolver);
    }

    /**
     * The tenant id, where it fits the `tenant_id` column. A longer one is refused here, where it is
     * resolved, so no write is begun with a value the column cannot hold.
     */
    private function fitting(string $id, string $resolver): string
    {
        $length = mb_strlen($id);

        if ($length > TenantIdTooLong::MAX_LENGTH) {
            throw TenantIdTooLong::from($resolver, $length);
        }

        return $id;
    }

    /**
     * Run $callback with the tenant pinned to $tenantId, then restore the previous resolver.
     *
     * A cross-tenant system sweep (scheduler/console) has no ambient tenant — there is no
     * authenticated user, so the app's resolver yields nothing and current() falls back to the
     * shared '' bucket. A row written that way would land outside the tenant it belongs to,
     * making the proof invisible to that tenant's own queries. The sweeps therefore pin the
     * tenant of the version they are processing around every write.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return mixed what `$callback` returns, whatever its type
     *
     * @phpstan-return TReturn
     */
    public function forTenant(string $tenantId, Closure $callback): mixed
    {
        $previous = $this->resolver;
        $this->resolver = static fn (): string => $tenantId;

        try {
            return $callback();
        } finally {
            $this->resolver = $previous;
        }
    }

    /**
     * How the application steps out of its own binding to a tenant for work that reaches a subject's
     * rows in every tenant.
     *
     * The erasure of a subject, `ConsentManager::forget()`, reads and writes again every row that
     * names them, in whichever tenant it stands: an account several tenants share has consents under
     * each of them, and the rows of a tenant that was deleted stay as proof. An application that
     * binds each transaction to the tenant of its request in the database, with a row level security
     * policy on `tenant_id`, hides the rows of every other tenant from that work, and they keep naming
     * the person without an error. The frame is where the application lifts that binding for exactly
     * this work and restores it afterwards.
     *
     * The frame is handed the work and runs it, once, inside the transaction the package opened on its
     * connection, and the package goes on with what the work returned. A frame that returns without
     * running it is refused with a LogicException, since the erasure would not have happened. Where the
     * work throws, the frame need not restore anything: the transaction around it is rolled back, and
     * a setting made with `set_config(..., true)` goes back with it.
     *
     * Without a frame the work runs as it is.
     *
     * @param  Closure(Closure(): mixed): mixed  $frame
     */
    public function acrossTenantsUsing(Closure $frame): void
    {
        $this->acrossTenantsFrame = $frame;
    }

    /**
     * Run $work, which reaches a subject's rows in every tenant, inside the frame registered with
     * {@see acrossTenantsUsing()}, or as it is where none is registered, and return what it returned.
     *
     * An application runs its own reading of a subject's rows in every tenant through here as well, an
     * export of everything stored about a person for example, so that one frame serves both.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $work
     * @return mixed what `$work` returns, whatever its type
     *
     * @phpstan-return TReturn
     *
     * @throws LogicException when the frame returns without having run the work
     */
    public function acrossTenants(Closure $work): mixed
    {
        $frame = $this->acrossTenantsFrame;

        if (! $frame instanceof Closure) {
            return $work();
        }

        // Every run is kept, and the last one counts: a frame that tries the work again after the
        // database rolled it back as a deadlock runs it more than once, and only the last run stands.
        $runs = [];

        $frame(static function () use ($work, &$runs): void {
            $runs[] = $work();
        });

        if ($runs === []) {
            throw new LogicException('The frame registered with TenantContext::acrossTenantsUsing() returned without running the work it was handed.');
        }

        return $runs[array_key_last($runs)];
    }
}
