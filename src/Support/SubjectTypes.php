<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Every spelling a subject's type can stand under in the ledgers: the one `getMorphClass()` returns
 * today, and the class name where a morph map gives the class an alias.
 *
 * An application that registers a map after its ledgers hold rows has older rows under the class
 * name and newer ones under the alias. The older rows cannot be rewritten: `subject_type` is part of
 * every row's hash, so a rewritten row no longer matches the link its successor carries, and
 * `legal_notices` is an append-only proof of delivery. So the package writes under `getMorphClass()`
 * and reads under every spelling here, and two rows of one subject are one subject to every reader.
 */
final class SubjectTypes
{
    /**
     * The spellings to read a subject's rows under, the current one first.
     *
     * @return non-empty-list<string>
     */
    public static function of(Model $subject): array
    {
        $current = (string) $subject->getMorphClass();

        return $current === $subject::class ? [$current] : [$current, $subject::class];
    }

    /**
     * The spellings of every subject given, each once, for a reader over many subjects.
     *
     * @param  iterable<Model>  $subjects
     * @return list<string>
     */
    public static function ofAll(iterable $subjects): array
    {
        $types = [];

        foreach ($subjects as $subject) {
            foreach (self::of($subject) as $type) {
                $types[$type] = $type;
            }
        }

        return array_values($types);
    }

    /**
     * The spelling a stored type has today: the alias a morph map gives a class name, and the type
     * as stored where the map gives it none. Two rows of one subject come back with one type.
     */
    public static function current(string $type): string
    {
        $alias = array_search($type, Relation::morphMap(), true);

        // Cast because a morph alias may be written as a number, and PHP keeps such an array key as an int.
        return $alias === false ? $type : (string) $alias;
    }

    /**
     * Narrows a query to rows where two columns holding subject types name the same type: the same
     * spelling, or a class name in one and the alias a morph map gives it in the other. The values
     * are bound. Without a map it is the column comparison it always was.
     *
     * For a join that compares other columns as well. A subquery that finds the rows of a subject
     * takes {@see comparisons()} instead, because MySQL uses no index on the type for a condition
     * that compares it in two ways.
     */
    public static function whereSame(QueryBuilder $query, string $first, string $second): QueryBuilder
    {
        $map = Relation::morphMap();

        return $query->where(static function (QueryBuilder $same) use ($first, $second, $map): void {
            $same->whereColumn($first, $second);

            foreach ($map as $alias => $class) {
                $same->orWhere(static fn (QueryBuilder $pair): QueryBuilder => $pair->where($first, $class)->where($second, (string) $alias))
                    ->orWhere(static fn (QueryBuilder $pair): QueryBuilder => $pair->where($first, (string) $alias)->where($second, $class));
            }
        });
    }

    /**
     * The comparisons that find the rows of a subject under every spelling of its type, each for a
     * subquery of its own: `$type` is the column those rows hold the type in, `$of` the column of the
     * row the subquery belongs to. Without a map there is one, the comparison of the two columns.
     *
     * They stand apart because each compares the type with one value, which every engine looks up in
     * an index. Joined by `or` in one subquery they would have MySQL read every row of the document
     * for each row of the query.
     *
     * @return non-empty-list<Closure(QueryBuilder): QueryBuilder>
     */
    public static function comparisons(string $type, string $of): array
    {
        $spellings = [];

        foreach (Relation::morphMap() as $alias => $class) {
            $spellings[] = [$class, (string) $alias];
            $spellings[] = [(string) $alias, $class];
        }

        return [
            static fn (QueryBuilder $rows): QueryBuilder => $rows->whereColumn($type, $of),
            ...self::comparisonsWith($spellings, $type, $of),
        ];
    }

    /**
     * The comparisons that find the rows a subject has under the alias of its type, where `$of` holds
     * the class name, each for a subquery of its own ({@see comparisons()}). Without a map there is
     * none.
     *
     * @return list<Closure(QueryBuilder): QueryBuilder>
     */
    public static function aliasComparisons(string $type, string $of): array
    {
        $spellings = [];

        foreach (Relation::morphMap() as $alias => $class) {
            $spellings[] = [$class, (string) $alias];
        }

        return self::comparisonsWith($spellings, $type, $of);
    }

    /**
     * One comparison for a whole map, with the other spelling of the type `$of` holds: a type the map
     * spells no other way is compared with null, which no row equals. A further one stands only where
     * the map gives a class more than one alias, or its own name.
     *
     * @param  list<array{string, string}>  $spellings  a type as it is stored, and its other spelling
     * @return list<Closure(QueryBuilder): QueryBuilder>
     */
    private static function comparisonsWith(array $spellings, string $type, string $of): array
    {
        $cases = [];

        foreach ($spellings as [$stored, $other]) {
            $case = 0;

            while (isset($cases[$case][$stored])) {
                $case++;
            }

            $cases[$case][$stored] = [$stored, $other];
        }

        return array_values(array_map(
            static fn (array $case): Closure => static fn (QueryBuilder $rows): QueryBuilder => $rows
                ->whereColumn($rows->raw('case '.$rows->getGrammar()->wrap($of).str_repeat(' when ? then ?', count($case)).' end'), '=', $type)
                ->addBinding(array_merge(...array_values($case)), 'where'),
            $cases,
        ));
    }

    /**
     * A column holding a subject type, as SQL that reads every spelling of one subject as the same
     * value: the alias a morph map gives a class wherever the column holds the class name. The class
     * names and the aliases are bindings of the placeholders, in their order, and the text holds
     * nothing but the column and the words of the case. Without a map it is the column as it stands,
     * so an application without one queries exactly as it did.
     *
     * @param  literal-string  $column  a column of the ledger, as the package names it
     * @return array{0: literal-string, 1: list<string>}
     */
    public static function currentIn(string $column): array
    {
        $bindings = [];

        foreach (Relation::morphMap() as $alias => $class) {
            $bindings[] = $class;
            $bindings[] = (string) $alias;
        }

        if ($bindings === []) {
            return [$column, []];
        }

        return ['case '.$column.str_repeat(' when ? then ?', intdiv(count($bindings), 2)).' else '.$column.' end', $bindings];
    }
}
