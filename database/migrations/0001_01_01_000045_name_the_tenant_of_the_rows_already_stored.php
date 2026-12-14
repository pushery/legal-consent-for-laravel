<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Pushery\LegalConsent\Support\MigrationLocks;
use Pushery\SQLens\Attributes\NoSqlOnDriver;
use Pushery\SQLens\Attributes\SqlensIgnore;

/**
 * Fill `tenant_id` on the rows the two tables of migration 000044 already hold.
 *
 * A notice attempt takes the tenant of its version, which `legal_documents` holds. A row of the token
 * registry takes the tenant of the ledger rows that carry its token, since a token is minted in one
 * tenant. Where those rows stand in more than one tenant, it takes the one its `lock_key` was hashed
 * from, together with the subject type and key a row names. A row whose token no ledger row carries
 * any more keeps `''`, and `legal-consent:prune` deletes it.
 *
 * It runs apart from 000044, so the lock that migration takes on each table is released before the
 * first row is written, and it writes one page of rows at a time.
 */
return new
#[SqlensIgnore(rules: ['GEN.L4.DOWN_MISSING'], reason: 'the values go with the column, which the rollback of migration 000044 drops, and writing them back would also take the tenant from every row stored since')]
class extends Migration
{
    /** How many rows one statement reads or writes. */
    private const int PAGE = 500;

    public function up(): void
    {
        MigrationLocks::bound();

        $this->attempts();
        $this->registry();
    }

    /**
     * Rolling back keeps the values: they go with the column, which migration 000044 drops on its way
     * back.
     */
    #[NoSqlOnDriver('pgsql', reason: 'the values it wrote go with the column migration 000044 drops on its way back')]
    #[NoSqlOnDriver('mysql', reason: 'the values it wrote go with the column migration 000044 drops on its way back')]
    public function down(): void
    {
        // Nothing to put back, as the docblock says.
    }

    /**
     * Each notice attempt takes the tenant of its version.
     */
    private function attempts(): void
    {
        $versions = DB::table('legal_notice_attempts')->distinct()->pluck('document_id')->all();

        foreach (array_chunk($versions, self::PAGE) as $page) {
            $tenants = DB::table('legal_documents')->whereIn('id', $page)->where('tenant_id', '!=', '')->pluck('tenant_id', 'id')
                ->filter(static fn (mixed $tenant): bool => is_string($tenant));

            foreach ($tenants as $version => $tenant) {
                DB::table('legal_notice_attempts')
                    ->where('document_id', $version)
                    ->where('tenant_id', '')
                    ->select('id')
                    ->chunkById(self::PAGE, static function (Collection $rows) use ($tenant): void {
                        DB::table('legal_notice_attempts')->whereIn('id', $rows->pluck('id')->all())->update(['tenant_id' => $tenant]);
                    });
            }
        }
    }

    /**
     * Each row of the token registry takes the tenant of the ledger rows that carry its token.
     */
    private function registry(): void
    {
        DB::table('legal_subject_tokens')
            ->where('tenant_id', '')
            ->whereNotNull('subject_token')
            ->select(['lock_key', 'subject_token'])
            ->chunkById(self::PAGE, function (Collection $rows): void {
                $tokens = $rows->pluck('subject_token', 'lock_key')->all();
                $carried = $this->carriedBy(array_values($tokens));

                foreach ($tokens as $key => $token) {
                    $lockKey = $this->text($key);
                    $tenant = $this->tenantOf($lockKey, $carried[$this->text($token)] ?? []);

                    if ($tenant !== '') {
                        DB::table('legal_subject_tokens')->where('lock_key', $lockKey)->update(['tenant_id' => $tenant]);
                    }
                }
            }, 'lock_key');
    }

    /**
     * The tenant of a registry row among the tenants, subject types and subject keys of the ledger rows
     * that carry its token: the only tenant they stand in, or the one its key was hashed from.
     *
     * @param  list<array{string, string, string}>  $rows
     */
    private function tenantOf(string $lockKey, array $rows): string
    {
        $tenants = array_values(array_unique(array_column($rows, 0)));

        if (count($tenants) === 1) {
            return $tenants[0];
        }

        foreach ($rows as [$tenant, $type, $key]) {
            if (hash('sha256', implode("\0", [$tenant, $type, $key])) === $lockKey) {
                return $tenant;
            }
        }

        return '';
    }

    /**
     * The tenant, subject type and subject key of each ledger row that carries one of these tokens, by
     * token. A row an erasure has stripped names its tenant and no subject.
     *
     * @param  array<array-key, mixed>  $tokens
     * @return array<string, list<array{string, string, string}>>
     */
    private function carriedBy(array $tokens): array
    {
        $carried = [];

        foreach (['legal_consents', 'legal_notices'] as $ledger) {
            $rows = DB::table($ledger)
                ->whereIn('subject_token', $tokens)
                ->distinct()
                ->get(['subject_token', 'tenant_id', 'subject_type', 'subject_id']);

            foreach ($rows as $row) {
                $carried[$this->text($row->subject_token ?? null)][] = [
                    $this->text($row->tenant_id ?? null),
                    $this->text($row->subject_type ?? null),
                    $this->text($row->subject_id ?? null),
                ];
            }
        }

        return $carried;
    }

    /**
     * A value read from a row as the string the hash was taken over.
     */
    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
};
