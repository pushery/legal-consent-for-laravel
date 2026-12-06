<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pushery\LegalConsent\Support\IndexName;
use Pushery\LegalConsent\Support\MigrationLocks;
use Pushery\LegalConsent\Support\TableLookup;
use Pushery\SQLens\Attributes\NoSqlOnDriver;

/**
 * Give an installation that migrated from an early release the two index names and the default of
 * `legal_documents.source_driver` that a fresh installation has.
 *
 * The early releases let Laravel name the index over `legal_consents (document_key,
 * document_major_version, action)` and the one over `legal_documents (key, locale, is_active,
 * enforce_from)`, and defaulted `source_driver` to `'database'`. The create migrations name both
 * indexes since, because the generated names pass the 64 characters MySQL allows once a table prefix
 * stands in front, and default the column to `'markdown'`. No later migration renamed or moved them,
 * so an updated installation and a fresh one differed in three places that no query of the package
 * notices and every comparison of two schemas does.
 *
 * An index is renamed where it stands under an older name: the one Laravel generates, led by the
 * table prefix where the connection sets `prefix_indexes` and without it where it does not, or the bare
 * name a release gave it before these names took the prefix. A fresh installation has none of them,
 * and nothing is renamed there. On SQLite a rename drops the index and creates it again on the same
 * columns; the table is not rebuilt.
 *
 * The default moves in place on PostgreSQL and MySQL. SQLite changes a default only by rebuilding the
 * table, and a rebuild drops the triggers that guard the proof columns of `legal_documents`, so SQLite
 * keeps the default it has. No row the package writes reads it: `LegalDocumentPublisher` sets
 * `source_driver` on every version it publishes, and the model refuses a mass-assigned row.
 */
return new class extends Migration
{
    /**
     * Each index this migration names, its table => its columns and the name the create migration gives it.
     *
     * @var array<string, array{list<string>, string}>
     */
    private const array INDEXES = [
        'legal_consents' => [['document_key', 'document_major_version', 'action'], 'legal_consents_doc_major_action_idx'],
        'legal_documents' => [['key', 'locale', 'is_active', 'enforce_from'], 'legal_documents_key_locale_active_idx'],
    ];

    public function up(): void
    {
        $driver = DB::connection()->getDriverName();
        $setsTheDefault = in_array($driver, ['pgsql', 'mysql'], true);
        $prefix = DB::connection()->getTablePrefix();

        // The statement below is written by hand, so the prefix it carries is refused before the first
        // statement of this migration when it is not a bare identifier fragment, as at every other
        // hand-written site of the package: MySQL does not roll a half-run migration back.
        if ($setsTheDefault && preg_match('/^\w*\z/', $prefix) !== 1) {
            throw new RuntimeException("refusing to build legal_documents DDL for an unexpected table prefix: {$prefix}");
        }

        MigrationLocks::bound();

        foreach (self::INDEXES as $table => [$columns, $name]) {
            $this->renameAnOlderName($table, $columns, IndexName::of($name), $name);
        }

        if ($setsTheDefault) {
            $grammar = DB::connection()->getSchemaGrammar();

            DB::statement('ALTER TABLE '.$grammar->wrapTable('legal_documents').' ALTER COLUMN '.$grammar->wrap('source_driver')
                ." SET DEFAULT 'markdown'");
        }
    }

    /**
     * Rolling back keeps both names and the default: they are what a fresh installation had before this
     * migration ran, and no earlier migration finds either index by an older name.
     */
    #[NoSqlOnDriver('pgsql', reason: 'the names and the default it gives are the ones a fresh installation had before it ran, so a rollback keeps them')]
    #[NoSqlOnDriver('mysql', reason: 'the names and the default it gives are the ones a fresh installation had before it ran, so a rollback keeps them')]
    public function down(): void
    {
        // Nothing to put back, as the docblock says.
    }

    /**
     * Renames the index over $columns to $target where the table carries it under an older name, and
     * leaves it where it carries $target already or no index under any of these names.
     *
     * @param  list<string>  $columns
     */
    private function renameAnOlderName(string $table, array $columns, string $target, string $bare): void
    {
        if (Schema::hasIndex(TableLookup::qualified($table), $target)) {
            return;
        }

        foreach ($this->olderNames($table, $columns, $bare) as $older) {
            if ($older !== $target && Schema::hasIndex(TableLookup::qualified($table), $older)) {
                Schema::table($table, static function (Blueprint $blueprint) use ($older, $target): void {
                    $blueprint->renameIndex($older, $target);
                });

                return;
            }
        }
    }

    /**
     * The names an earlier release left on the index: the one Laravel generates with the table prefix in
     * front and the one without it, as `prefix_indexes` decides, and the bare name a release gave before
     * these names took the prefix.
     *
     * @param  list<string>  $columns
     * @return list<string>
     */
    private function olderNames(string $table, array $columns, string $bare): array
    {
        $generated = static fn (string $table): string => str_replace(['-', '.'], '_', strtolower($table.'_'.implode('_', $columns).'_index'));

        return array_values(array_unique([$generated(DB::connection()->getTablePrefix().$table), $generated($table), $bare]));
    }
};
