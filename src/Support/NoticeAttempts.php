<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Support;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pushery\LegalConsent\Models\LegalDocument;
use stdClass;

/**
 * Each change notice on its way, or failed, per subject and version.
 *
 * The notice sweep reads this to decide whom a version still owes a notice: not a subject whose
 * notice is still in the queue, and not one whose notice has failed `notifications.max_attempts`
 * times. The failure listener writes it, the delivery listener deletes the row once a notice went
 * out, and `legal-consent:renotify` forgets a version's rows so that every subject is tried again.
 *
 * An attempt that came to nothing brings its version back on the sweep, for its own subject and
 * nobody else, and one whose subject the version owes no notice any more is forgotten by the next
 * sweep of that version ({@see settle()}).
 *
 * An installation that has not run migration 000032 yet has no such table, and everything here then
 * does nothing: the sweep behaves as it did before the table existed.
 *
 * Each row carries the tenant of its version in `tenant_id` from migration 000044 on, so a policy
 * that binds a transaction to its tenant reads the row as it reads the ledgers.
 */
final class NoticeAttempts
{
    public const string TABLE = 'legal_notice_attempts';

    /**
     * How far the clock of a worker's host may run behind that of the sweep's, in minutes. A worker
     * dates the failure it reports by its own clock, so one from the minutes before a sweep began may
     * have arrived while it was running.
     */
    private const int CLOCK_TOLERANCE = 5;

    /**
     * The most failures a row can count on every engine. PostgreSQL has no unsigned type, so the
     * unsigned `smallint` of the migration ends there at this number, and a query that compares the
     * column with a higher one is refused.
     */
    private const int COUNT_LIMIT = 32767;

    public static function tracked(): bool
    {
        return TableLookup::exists(self::TABLE);
    }

    /**
     * The tenant of the version, as a row about it carries it, where the table has the column. An
     * installation that has not run migration 000044 yet writes its rows without one.
     *
     * @return array{tenant_id?: string}
     */
    private static function tenantOf(LegalDocument $version): array
    {
        return Schema::hasColumn(TableLookup::qualified(self::TABLE), TenantContext::COLUMN)
            ? [TenantContext::COLUMN => $version->tenant_id ?? '']
            : [];
    }

    /**
     * How often one subject's notice is attempted before the sweep stops and reports it instead: the
     * configured number, and never more than a row can count.
     */
    public static function maxAttempts(): int
    {
        $configured = IntegerSetting::from(config('legal-consent.notifications.max_attempts'));

        return $configured !== null && $configured >= 1 ? min($configured, self::COUNT_LIMIT) : 3;
    }

    /**
     * The moment before which a queued notice that was neither delivered nor failed counts as lost,
     * seen from now or from the moment given.
     */
    public static function staleBefore(?CarbonImmutable $at = null): CarbonImmutable
    {
        $configured = IntegerSetting::from(config('legal-consent.notifications.requeue_after_minutes'));

        return ($at ?? CarbonImmutable::now())->subMinutes($configured !== null && $configured >= 1 ? $configured : 1440);
    }

    /**
     * Records that these subjects' notices for the version are on their way.
     *
     * A notice queued earlier that came back neither delivered nor failed within the window was lost
     * on the way, and that counts as an attempt: otherwise a queue that never runs would have the
     * same subjects queued again after every window, without end.
     *
     * Returns the record with the rows as they stood before it, so that a run which stops before
     * handing these notices over can put them back ({@see QueuedNotices::putBack()}), and null where
     * nothing was recorded.
     *
     * @param  Collection<int, Model>  $subjects
     */
    public static function queued(LegalDocument $version, Collection $subjects): ?QueuedNotices
    {
        if ($subjects->isEmpty() || ! self::tracked()) {
            return null;
        }

        $now = CarbonImmutable::now();
        $stale = self::staleBefore();
        $tenant = self::tenantOf($version);
        $before = $subjects->mapWithKeys(static fn (Model $subject): array => [(string) SubjectKey::pairFor($subject) => null])->all();

        self::underTheCurrentType($version, $subjects);

        foreach ($subjects->groupBy(static fn (Model $subject): string => (string) $subject->getMorphClass()) as $type => $group) {
            $ids = $group->map(SubjectKey::for(...))->all();

            $rows = DB::table(self::TABLE)
                ->where('document_id', $version->getKey())
                ->where('subject_type', (string) $type)
                ->whereIn('subject_id', $ids)
                ->get(['subject_id', 'queued_at', 'failures', 'failed_at']);

            foreach ($rows as $row) {
                $before[SubjectKey::pair((string) $type, (string) SubjectKey::from($row->subject_id))] = [
                    'queued_at' => $row->queued_at,
                    'failures' => $row->failures,
                    'failed_at' => $row->failed_at,
                ];
            }

            DB::table(self::TABLE)
                ->where('document_id', $version->getKey())
                ->where('subject_type', (string) $type)
                ->whereIn('subject_id', $ids)
                ->whereNull('failed_at')
                ->where('queued_at', '<=', $stale)
                ->increment('failures');
        }

        DB::table(self::TABLE)->upsert(
            $subjects->map(static fn (Model $subject): array => [
                'document_id' => $version->getKey(),
                'subject_type' => (string) $subject->getMorphClass(),
                'subject_id' => SubjectKey::for($subject),
                'queued_at' => $now,
                'failures' => 0,
                'failed_at' => null,
                ...$tenant,
            ])->all(),
            ['document_id', 'subject_type', 'subject_id'],
            // An existing row keeps its count of failures and is on its way again.
            ['queued_at', 'failed_at'],
        );

        return new QueuedNotices($version, $now, $before);
    }

    /**
     * Records one failed attempt for this subject and version, and returns how many there have been.
     */
    public static function failed(LegalDocument $version, Model $subject): int
    {
        if (! self::tracked()) {
            return 0;
        }

        $key = [
            'document_id' => $version->getKey(),
            'subject_type' => (string) $subject->getMorphClass(),
            'subject_id' => SubjectKey::for($subject),
        ];
        $now = CarbonImmutable::now();

        self::underTheCurrentType($version, new Collection([$subject]));

        if (self::countUp($key, $now) === 0) {
            // A notice sent outside the sweep, by a consumer or a re-run, has no row yet. A row that
            // stands at the limit already is found by the insert and stays as it is. The insert runs in
            // a transaction of its own, a savepoint inside the host's: on PostgreSQL a unique violation
            // aborts the transaction it happens in, and the increment below would fail with it.
            try {
                DB::transaction(static fn (): bool => DB::table(self::TABLE)->insert([...$key, 'queued_at' => $now, 'failures' => 1, 'failed_at' => $now, ...self::tenantOf($version)]));
            } catch (UniqueConstraintViolationException) {
                self::countUp($key, $now);
            }
        }

        $failures = DB::table(self::TABLE)->where($key)->value('failures');

        return is_numeric($failures) ? (int) $failures : 0;
    }

    /**
     * Brings the rows that stand under the class name of these subjects to the alias a morph map has
     * given that class since, so one subject has one row and its count goes on ({@see SubjectTypes}).
     * Where a row stands under the alias as well, that one stays and the older one is dropped.
     *
     * A row in the ledgers keeps the type it was written with, because it is evidence. A row here says
     * what the sweep does next, so it takes the type the sweep writes under.
     *
     * The two spellings are told apart here, and each row is addressed by its id. MySQL compares the
     * type without regard to case, so asked for the class name it answers with the row under an alias
     * that differs from it in nothing else, and that row is the one that stays.
     *
     * @param  Collection<int, Model>  $subjects
     */
    private static function underTheCurrentType(LegalDocument $version, Collection $subjects): void
    {
        foreach ($subjects->groupBy(static fn (Model $subject): string => $subject::class) as $group) {
            $spellings = SubjectTypes::of($group->firstOrFail());
            $type = $spellings[0];

            if (count($spellings) === 1) {
                continue;
            }

            $rows = DB::table(self::TABLE)
                ->where('document_id', $version->getKey())
                ->whereIn('subject_type', $spellings)
                ->whereIn('subject_id', $group->map(SubjectKey::for(...))->all())
                ->get(['id', 'subject_type', 'subject_id']);
            $current = $rows->filter(static fn (stdClass $row): bool => $row->subject_type === $type);
            $older = $rows->diffKeys($current);

            if ($older->isEmpty()) {
                continue;
            }

            $dropped = $older->whereInStrict('subject_id', $current->pluck('subject_id')->all());

            DB::table(self::TABLE)->whereIn('id', $dropped->pluck('id')->all())->delete();
            DB::table(self::TABLE)->whereIn('id', $older->diffKeys($dropped)->pluck('id')->all())->update(['subject_type' => $type]);
        }
    }

    /**
     * Counts one more failure on the row unless it stands at the limit of its column, and returns how
     * many rows that was.
     *
     * @param  array{document_id: mixed, subject_type: string, subject_id: string|null}  $key
     */
    private static function countUp(array $key, CarbonImmutable $now): int
    {
        return DB::table(self::TABLE)
            ->where($key)
            ->where('failures', '<', self::COUNT_LIMIT)
            ->increment('failures', 1, ['failed_at' => $now]);
    }

    /**
     * Uses up the attempts of this subject for the version: its notice may have arrived, nobody can prove
     * that it did, and another one could reach the subject a second time.
     *
     * The row is counted up to the most it can hold, so a limit raised later does not bring the notice
     * back. The subject counts as given up from here on, and every run names it until the version is
     * renotified.
     */
    public static function exhaust(LegalDocument $version, Model $subject): void
    {
        // Counted first, so that a row is there to close, dated by this send.
        if (self::failed($version, $subject) > 0) {
            DB::table(self::TABLE)
                ->where('document_id', $version->getKey())
                ->where('subject_type', (string) $subject->getMorphClass())
                ->where('subject_id', SubjectKey::for($subject))
                ->update(['failures' => self::COUNT_LIMIT]);
        }
    }

    /**
     * Forgets the attempts once the notice went out: the proof row answers from here on. Under either
     * spelling of the subject's type, because the notice may have been queued before a morph map.
     */
    public static function delivered(LegalDocument $version, Model $subject): void
    {
        if (! self::tracked()) {
            return;
        }

        $subjectId = SubjectKey::for($subject);

        // A subject without a key has no attempts to forget, and `subject_id = null` names nobody.
        if ($subjectId === null) {
            return;
        }

        DB::table(self::TABLE)
            ->where('document_id', $version->getKey())
            ->whereIn('subject_type', SubjectTypes::of($subject))
            ->where('subject_id', $subjectId)
            ->delete();
    }

    /**
     * Forgets every attempt recorded for the version, and returns how many rows that was.
     */
    public static function forgetVersion(LegalDocument $version): int
    {
        return self::tracked() ? DB::table(self::TABLE)->where('document_id', $version->getKey())->delete() : 0;
    }

    /**
     * Forgets every attempt recorded for the subject.
     */
    public static function forgetSubject(string $subjectType, string $subjectId): void
    {
        if (self::tracked()) {
            DB::table(self::TABLE)->where('subject_type', $subjectType)->where('subject_id', $subjectId)->delete();
        }
    }

    /**
     * Forgets the attempts of the version that were due when its sweep began and that the sweep did
     * not take up.
     *
     * A sweep that ran to its end has served every subject with an attempt due, and each of them has a
     * new attempt on record since, or none once its notice went out. An attempt that still stands as it
     * did belongs to a subject the version owes nothing any more: its account is gone, it has agreed to
     * the version or ended the document since, or its notice no longer goes out by mail. An account that
     * a global scope hides from the sweep, as a soft delete does, counts as gone. Left in place, the
     * attempt would bring the version back on every run.
     *
     * A failure reported while the sweep was running stays for the next one: the subject was passed
     * over, because its notice was still on its way when the sweep read it.
     */
    public static function settle(LegalDocument $version, CarbonImmutable $began): void
    {
        if (! self::tracked()) {
            return;
        }

        DB::table(self::TABLE)
            ->where('document_id', $version->getKey())
            ->where('failures', '<', self::maxAttempts())
            ->where(static fn (QueryBuilder $due): QueryBuilder => $due
                ->where('failed_at', '<', $began->subMinutes(self::CLOCK_TOLERANCE))
                ->orWhere(static fn (QueryBuilder $lost): QueryBuilder => $lost
                    ->whereNull('failed_at')
                    ->where('queued_at', '<=', self::staleBefore($began))))
            ->delete();
    }

    /**
     * Narrows a query over `legal_consents` to the subjects the version still owes a notice attempt:
     * none whose notice is on its way, and none whose notice failed too often.
     *
     * A version with a watermark has been handed to its whole audience by an earlier sweep, and what
     * it still owes is the attempts that came to nothing. So there the query keeps the subjects of
     * those alone: a party that joined since the sweep is not written to because the mail of another
     * one was refused.
     */
    public static function whereStillOwed(QueryBuilder $query, LegalDocument $version): QueryBuilder
    {
        if (! self::tracked()) {
            return $query;
        }

        foreach (self::ofTheSubject($version) as $attemptOfTheSubject) {
            $query->whereNotExists(
                static fn (QueryBuilder $attempt): QueryBuilder => $attemptOfTheSubject($attempt)
                    ->where(static fn (QueryBuilder $blocking): QueryBuilder => $blocking
                        ->where(self::TABLE.'.failures', '>=', self::maxAttempts())
                        ->orWhere(static fn (QueryBuilder $onItsWay): QueryBuilder => $onItsWay
                            ->whereNull(self::TABLE.'.failed_at')
                            ->where(self::TABLE.'.queued_at', '>', self::staleBefore()))),
            );
        }

        return $version->notified_at === null
            ? $query
            : self::whereAttempted($query, $version, self::whereDue(...));
    }

    /**
     * Narrows a query over `legal_consents` to the subjects whose notice for the version failed
     * `notifications.max_attempts` times.
     */
    public static function whereGivenUp(QueryBuilder $query, LegalDocument $version): QueryBuilder
    {
        return self::whereAttempted(
            $query,
            $version,
            static fn (QueryBuilder $attempt): QueryBuilder => $attempt->where(self::TABLE.'.failures', '>=', self::maxAttempts()),
        );
    }

    /**
     * Narrows a query over `legal_consents` to the subjects with an attempt for the version that
     * `$which` keeps.
     *
     * @param  Closure(QueryBuilder): QueryBuilder  $which
     */
    private static function whereAttempted(QueryBuilder $query, LegalDocument $version, Closure $which): QueryBuilder
    {
        return $query->where(static function (QueryBuilder $attempted) use ($version, $which): void {
            foreach (self::ofTheSubject($version) as $attemptOfTheSubject) {
                $attempted->orWhereExists(static fn (QueryBuilder $attempt): QueryBuilder => $which($attemptOfTheSubject($attempt)));
            }
        });
    }

    /**
     * The attempts of the version that belong to the subject of a row in `legal_consents`, one
     * subquery per spelling of its type ({@see SubjectTypes::comparisons()}): an attempt written after
     * a morph map stands under the alias, the consent it was owed for may stand under the class name.
     *
     * @return non-empty-list<Closure(QueryBuilder): QueryBuilder>
     */
    private static function ofTheSubject(LegalDocument $version): array
    {
        return array_map(
            static fn (Closure $ofTheSubject): Closure => static fn (QueryBuilder $attempt): QueryBuilder => $ofTheSubject($attempt->from(self::TABLE))
                ->whereColumn(self::TABLE.'.subject_id', 'legal_consents.subject_id')
                ->where(self::TABLE.'.document_id', $version->getKey()),
            SubjectTypes::comparisons(self::TABLE.'.subject_type', 'legal_consents.subject_type'),
        );
    }

    /**
     * Widens a query over the versions to those with a notice to try again: one that failed and may
     * be retried, or one that was lost on its way.
     *
     * @template TModel of LegalDocument
     *
     * @param  EloquentBuilder<TModel>  $query
     * @return EloquentBuilder<TModel>
     */
    public static function orWhereRetryDue(EloquentBuilder $query): EloquentBuilder
    {
        if (! self::tracked()) {
            return $query;
        }

        $model = $query->getModel();
        $documentKey = $model->getTable().'.'.$model->getKeyName();

        return $query->orWhereExists(
            static fn (QueryBuilder $attempt): QueryBuilder => self::whereDue($attempt->from(self::TABLE)
                ->whereColumn(self::TABLE.'.document_id', $documentKey)),
        );
    }

    /**
     * Narrows a query over the attempts to those to try again: one that failed and may be retried, or
     * one that was lost on its way.
     */
    private static function whereDue(QueryBuilder $attempt): QueryBuilder
    {
        return $attempt->where(self::TABLE.'.failures', '<', self::maxAttempts())
            ->where(static fn (QueryBuilder $retry): QueryBuilder => $retry
                ->whereNotNull(self::TABLE.'.failed_at')
                ->orWhere(self::TABLE.'.queued_at', '<=', self::staleBefore()));
    }

    /**
     * Narrows a query over the versions to those with a notice that failed
     * `notifications.max_attempts` times, and to none where no attempt is recorded.
     *
     * @template TModel of LegalDocument
     *
     * @param  EloquentBuilder<TModel>  $query
     * @return EloquentBuilder<TModel>
     */
    public static function whereAnyGivenUp(EloquentBuilder $query): EloquentBuilder
    {
        if (! self::tracked()) {
            return $query->whereKey([]);
        }

        $model = $query->getModel();
        $documentKey = $model->getTable().'.'.$model->getKeyName();

        return $query->whereExists(
            static fn (QueryBuilder $attempt): QueryBuilder => $attempt->from(self::TABLE)
                ->whereColumn(self::TABLE.'.document_id', $documentKey)
                ->where(self::TABLE.'.failures', '>=', self::maxAttempts()),
        );
    }
}
