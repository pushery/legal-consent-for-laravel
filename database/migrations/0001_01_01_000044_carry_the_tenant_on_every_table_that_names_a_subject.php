<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pushery\LegalConsent\Support\MigrationLocks;
use Pushery\SQLens\Attributes\SqlensAllowDestructive;
use Pushery\SQLens\Attributes\SqlensIgnore;

/**
 * Carry the tenant in `tenant_id` on the two tables that name a subject without it.
 *
 * `legal_notice_attempts` names a subject by `subject_type` and `subject_id`, and its version only by
 * `document_id`. `legal_subject_tokens` holds the tenant only inside the hash `lock_key`. An
 * application that binds each transaction to its tenant with a row level security policy on
 * `tenant_id` reads a column of the row, so both tables get the one the ledgers have: 64 characters,
 * `''` for the shared bucket, and on MySQL the byte collation migration 000033 gives the others.
 *
 * Migration 000045 fills the column of the rows that are already there, and the package writes it on
 * every row from here on.
 */
return new
#[SqlensAllowDestructive(reason: 'down() drops only the two columns up() adds, and the package writes them on every row it stores')]
#[SqlensIgnore(rules: ['PG.L3.RISKY_OPS_SINGLE_TX'], reason: 'each table gains a column with a constant default, which PostgreSQL 11 and later write to the catalog alone, MigrationLocks bounds the wait for each lock to 3 s, and one transaction leaves neither table half done')]
class extends Migration
{
    /** The tables that name a subject without their tenant. */
    private const array TABLES = ['legal_notice_attempts', 'legal_subject_tokens'];

    public function up(): void
    {
        MigrationLocks::bound();

        $mysql = DB::connection()->getDriverName() === 'mysql';

        foreach (self::TABLES as $table) {
            Schema::table($table, static function (Blueprint $blueprint) use ($mysql): void {
                $column = $blueprint->string('tenant_id', 64)->default('');

                if ($mysql) {
                    $column->collation('utf8mb4_0900_bin');
                }
            });
        }
    }

    public function down(): void
    {
        MigrationLocks::bound();

        foreach (self::TABLES as $table) {
            Schema::table($table, static function (Blueprint $blueprint): void {
                $blueprint->dropColumn('tenant_id');
            });
        }
    }
};
