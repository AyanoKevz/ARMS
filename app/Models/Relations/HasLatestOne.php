<?php

namespace App\Models\Relations;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;

/**
 * hasOne(...)->latestOfMany() — the newest row by primary key — whose
 * whereHas() / has() / doesntHave() checks stay cheap as the table grows.
 *
 * Laravel writes such a check as a join on
 *
 *     (SELECT MAX(id), parent_id FROM rows GROUP BY parent_id)
 *
 * which is not tied to the parent row being checked: every check groups the
 * whole table, every parent's rows. This writes it instead as
 *
 *     a row of this parent … with no newer row of the same parent
 *
 * which an index on (parent_id, id) answers from that parent's rows alone.
 * Same result (the newest by id), on MySQL, PostgreSQL and SQLite alike.
 *
 * Loading the relation (with() / load() / lazy) is Laravel's own, unchanged:
 * those queries already limit the aggregate to the parents being loaded.
 *
 * Only for latestOfMany() by the primary key with no further constraints on
 * the relation — a constrained one (->where(...)->latestOfMany()) would need
 * the same constraints on the newer row too.
 */
class HasLatestOne extends HasOne
{
    public function getRelationExistenceQuery(Builder $query, Builder $parentQuery, $columns = ['*'])
    {
        // HasOneOrMany's check (this parent's rows), without HasOne's
        // whole-table aggregate join.
        $query = HasOneOrMany::getRelationExistenceQuery($query, $parentQuery, $columns);

        $table   = $query->getModel()->getTable();
        $foreign = $this->getForeignKeyName();
        $key     = $query->getModel()->getKeyName();
        $newer   = $table . '_newer';

        return $query->whereNotExists(function ($sub) use ($table, $foreign, $key, $newer) {
            $sub->selectRaw('1')
                ->from("{$table} as {$newer}")
                ->whereColumn("{$newer}.{$foreign}", "{$table}.{$foreign}")
                ->whereColumn("{$newer}.{$key}", '>', "{$table}.{$key}");
        });
    }
}
