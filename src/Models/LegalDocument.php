<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Models;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Store;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Override;
use Pushery\LegalConsent\Enums\DocumentType;
use Pushery\LegalConsent\Enums\NoticeMode;
use Pushery\LegalConsent\Models\Concerns\BelongsToTenant;
use Pushery\LegalConsent\Models\Concerns\GuardsPublishedDocument;
use Pushery\LegalConsent\Models\Concerns\Replaceable;
use Pushery\LegalConsent\Support\ActivationLock;
use Pushery\LegalConsent\Support\LegalDocumentPublisher;
use Pushery\LegalConsent\Support\LegalDocumentReleaser;
use Pushery\LegalConsent\Support\TenantContext;

/**
 * One frozen, published version of a legal text.
 *
 * @property int $id
 * @property string $key
 * @property DocumentType $type
 * @property bool $requires_explicit_optin
 * @property string $locale
 * @property string $tenant_id
 * @property string $title
 * @property string $version
 * @property int $major_version
 * @property int $minor_version
 * @property int $patch_version
 * @property string $content_format
 * @property string $content
 * @property string $content_hash
 * @property string|null $source_hash the hash of the source text this version was rendered from; NULL on a row published before the package recorded it
 * @property string|null $render_fingerprint the renderer that produced this version's HTML; NULL on a row published before the package recorded it
 * @property string|null $ui_wording the acceptance sentence; NULL for an informational page, which asks the reader for nothing
 * @property string $source_driver
 * @property string|null $source_reference
 * @property string|null $source_version the version as the source counts it, beside the SemVer one; it decides nothing
 * @property bool $requires_reconsent
 * @property NoticeMode|null $notice_mode
 * @property string|null $change_class
 * @property string|null $regime
 * @property int|null $notice_period_days
 * @property int|null $objection_min_days
 * @property bool $offers_termination
 * @property bool $keeps_unmodified_offered
 * @property string|null $change_summary Superseded by legal_change_sets / legal_change_items. Never
 *                                       written and never read: it is varchar(255) and sits outside
 *                                       MUTABLE_AFTER_PUBLISH, so it can only be set at INSERT and
 *                                       never corrected — and a change description is usually a
 *                                       structured list, not a sentence. Left in place rather than
 *                                       dropped, because removing a column from this table costs a
 *                                       proof-trigger reinstall on three engines for no gain.
 * @property bool $is_active
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $announce_from
 * @property CarbonImmutable|null $enforce_from
 * @property CarbonImmutable|null $objection_deadline
 * @property CarbonImmutable|null $objection_closed_at
 * @property CarbonImmutable|null $notified_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 *
 * @method static Builder<LegalDocument> active()
 */
class LegalDocument extends Model
{
    use BelongsToTenant;
    use GuardsPublishedDocument;
    use Replaceable;

    protected $table = 'legal_documents';

    /**
     * Nothing is mass-assignable. A published row is the frozen text every acceptance is proved
     * against; its only legitimate writer is {@see LegalDocumentPublisher}'s
     * curated attribute array (forceCreate). Blocking mass assignment keeps a stray
     * LegalDocument::create($input) from planting a version nobody authored — the immutability
     * trigger already refuses edits after insert, so this closes the insert side.
     *
     * @var list<string>
     */
    protected $guarded = ['*'];

    /** @var list<string> */
    protected $hidden = ['content'];

    /**
     * The columns that may legitimately change after a version is published: activation
     * (`is_active`) plus the operational stamps written by the notice/objection sweeps.
     * Everything else on a published row is frozen proof.
     *
     * @var list<string>
     */
    public const array MUTABLE_AFTER_PUBLISH = ['is_active', 'updated_at', 'notified_at', 'objection_closed_at'];

    /**
     * How many ledger rows prove themselves against this version.
     *
     * Both links are checked, and the second is not redundant. `document_id` is the direct one, but
     * it is nullable and migration 000008 removed its foreign key on the grounds that every ledger
     * row is self-proving through its denormalized snapshots — so a row written without it, or one
     * re-inserted by a lawful rewrite, is still an acceptance of this exact text. Counted through
     * the query builder rather than the relation, because the model's tenant scope would hide the
     * rows of every other tenant and answer zero for a version they also accepted.
     *
     * A version loaded without its key, version or locale, through a select of its id alone for
     * example, reads the three from its own row, so the second link is checked for it as well.
     */
    private function consentsInEvidence(): int
    {
        [$key, $version, $locale] = $this->evidenceIdentity();

        return DB::table('legal_consents')
            ->where('document_id', $this->getKey())
            ->orWhere(fn (QueryBuilder $denormalized): QueryBuilder => $denormalized
                ->where('document_key', $key)
                ->where('document_version', $version)
                ->where('locale', $locale))
            ->count();
    }

    /**
     * The key, version and locale the ledger snapshots name this version by: as loaded, or read from
     * its row where the model was loaded without one of them, since a model held strictly refuses to
     * read an attribute it was not given.
     *
     * @return array{mixed, mixed, mixed} the three values as the row stores them, which the query
     *                                    compares without reading them
     */
    private function evidenceIdentity(): array
    {
        $attributes = $this->getAttributes();

        if (array_key_exists('key', $attributes) && array_key_exists('version', $attributes) && array_key_exists('locale', $attributes)) {
            return [$attributes['key'], $attributes['version'], $attributes['locale']];
        }

        $row = $this->newQueryWithoutScopes()->whereKey($this->getKey())->toBase()->first(['key', 'version', 'locale']);

        return [$row->key ?? null, $row->version ?? null, $row->locale ?? null];
    }

    /**
     * The notice mode of this version, resolving a legacy row that predates the column
     * (null `notice_mode`) from its `requires_reconsent` boolean.
     */
    public function noticeMode(): NoticeMode
    {
        // A row loaded without either column, through a narrow select, resolves as a legacy row that
        // asks for nothing, also where the model is held strictly and refuses to read what it was not given.
        $attributes = $this->getAttributes();
        $mode = array_key_exists('notice_mode', $attributes) ? $this->notice_mode : null;

        return $mode instanceof NoticeMode
            ? $mode
            : NoticeMode::fromLegacyReconsent(array_key_exists('requires_reconsent', $attributes) && (bool) $this->requires_reconsent);
    }

    /**
     * @return HasMany<LegalConsent, $this>
     */
    public function consents(): HasMany
    {
        return $this->hasMany(LegalConsent::model(), 'document_id');
    }

    /**
     * Only the active version of a (key, locale).
     *
     * @param  Builder<LegalDocument>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * The active version of a (key, locale), and every earlier version of the same major.
     *
     * A later version of a major replaces the active row without ending what an earlier version of
     * that major set in motion: the notices it still owes and the objection window it opened. A new
     * major is what ends them, which is why the match is on the major and not on the key.
     *
     * @param  Builder<LegalDocument>  $query
     */
    public function scopeOfTheActiveMajor(Builder $query): void
    {
        $table = $this->getTable();

        $query->where(static fn (Builder $versions): Builder => $versions
            ->where('is_active', true)
            ->orWhereExists(static fn (QueryBuilder $active): QueryBuilder => $active
                ->from($table.' as active_version')
                ->whereColumn('active_version.key', $table.'.key')
                ->whereColumn('active_version.locale', $table.'.locale')
                ->whereColumn('active_version.tenant_id', $table.'.tenant_id')
                ->whereColumn('active_version.major_version', $table.'.major_version')
                ->where('active_version.is_active', true)));
    }

    /**
     * A mandatory, active version whose enforcement window has opened.
     */
    public function isEnforceable(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return $this->is_active
            && ! $this->requires_explicit_optin
            && $this->enforce_from instanceof CarbonImmutable
            && $this->enforce_from->lessThanOrEqualTo($now);
    }

    /**
     * Make this the single active version of its (key, locale). The database holds the same
     * invariant on every engine: a partial unique index on PostgreSQL and SQLite, a unique
     * index over a generated column on MySQL.
     */
    public function activate(): void
    {
        // Serialize concurrent activations of the same document. Without the lock, two concurrent
        // publishes would each deactivate the other's predecessors, and the database's
        // one-active-version constraint would refuse the second one; with it, the second one
        // waits its turn. A row lock is not enough: on a first publish there are no rows to lock,
        // so the set is serialized by name instead.
        //
        // Already inside a transaction? Then an orchestrating caller — the atomic multi-locale
        // releaser — owns this: it holds the very same lock across the OUTER transaction, while a
        // lock taken here would be released when this method returns, before that commit. That is
        // false comfort, not serialization, and re-taking the shared name would self-deadlock. The
        // rule is therefore explicit: whoever opens the transaction owns the lock.
        if (ActivationLock::ownedByCaller()) {
            $this->activateNow();

            return;
        }

        $this->activateSerialized();
    }

    /**
     * Take the activation lock, then activate. Public because it is the whole serialization path and
     * must be exercisable on its own: a transactional test suite can never reach it through
     * activate(), which correctly delegates whenever a transaction is already open.
     */
    public function activateSerialized(): void
    {
        // Which stores cannot serialize, what happens when they cannot, and the two timeouts all
        // live in ActivationLock — the same lock the releaser and the publisher take, resolved and
        // degraded once rather than once per caller.
        ActivationLock::serialize($this->key, 'activation', function (): void {
            $this->activateNow();
        });
    }

    /** The activation itself. Always transactional; the caller decides who holds the lock. */
    private function activateNow(): void
    {
        DB::transaction(function (): void {
            static::model()::query()
                ->where('key', $this->key)
                ->where('locale', $this->locale)
                ->whereKeyNot($this->getKey())
                ->update(['is_active' => false]);

            $this->forceFill(['is_active' => true])->save();
        });
    }

    /**
     * The name the one-active-version set is serialized under: one lock per (tenant, key).
     *
     * Deliberately not per locale, and deliberately the same name {@see LegalDocumentReleaser}
     * takes: an atomic multi-locale release and a single `legal-consent:publish` of the same
     * document must exclude each other. Two different lock names would let them interleave — which
     * is exactly how a "serialized" activation still ends with two active rows.
     */
    public function activationLockKey(): string
    {
        return self::activationLockName($this->key);
    }

    /** The shared lock name, so every writer of a document's active version queues on one lock. */
    public static function activationLockName(string $key): string
    {
        return sprintf('legal-consent:activate:%s:%s', app(TenantContext::class)->current(), $key);
    }

    /**
     * The cache store the activation lock lives on — the package's own
     * (`legal-consent.cache.store`), not whatever happens to be the app default.
     *
     * Public and static because it has two callers, {@see LegalDocumentReleaser} among them, and
     * both must take the lock on the same store. Through the bare `Cache` facade, which resolves the
     * app default, a release and a `legal-consent:publish` of the same document would hold two
     * different locks as soon as an operator sets `LEGAL_CONSENT_CACHE_STORE`, and stop excluding
     * each other.
     *
     * The serialization is only as real as the store's lock. `array` and `null` both implement
     * LockProvider — so an interface check alone would call them serializing — but an array lock is
     * process-local and a null lock always succeeds, so neither serializes anything. On those stores
     * the one-active-version constraint of the database still holds on every engine, and a second
     * concurrent activation fails with a constraint violation instead of waiting its turn. Use redis, memcached or database in production.
     */
    public static function activationLockStore(): Store
    {
        $name = config('legal-consent.cache.store');

        return Cache::store(is_string($name) ? $name : null)->getStore();
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'type' => DocumentType::class,
            'requires_explicit_optin' => 'boolean',
            'major_version' => 'integer',
            'minor_version' => 'integer',
            'patch_version' => 'integer',
            'requires_reconsent' => 'boolean',
            'notice_mode' => NoticeMode::class,
            'notice_period_days' => 'integer',
            'objection_min_days' => 'integer',
            'offers_termination' => 'boolean',
            'keeps_unmodified_offered' => 'boolean',
            'is_active' => 'boolean',
            'published_at' => 'immutable_datetime',
            'announce_from' => 'immutable_datetime',
            'enforce_from' => 'immutable_datetime',
            'objection_deadline' => 'immutable_datetime',
            'objection_closed_at' => 'immutable_datetime',
            'notified_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
