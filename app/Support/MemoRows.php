<?php

namespace App\Support;

/**
 * W266 MIXXTUNE_PUBLISH_SPEED
 *
 * Stands in for a query builder whose rows are already in memory. The report publisher asks for the same
 * lines of one report once per owner (hundreds of times); with this the lines are read from the database
 * once and every later "query" just walks the list. Only chunkById() does anything - every other builder
 * call (where, select, orderBy ...) was already applied when the rows were loaded and is accepted as is.
 */
class MemoRows
{
    /** @param array<int, object> $rows */
    public function __construct(private array $rows)
    {
    }

    public function chunkById(int $count, callable $callback): bool
    {
        foreach (array_chunk($this->rows, max(1, $count)) as $chunk) {
            if ($callback(collect($chunk)) === false) {
                return false;
            }
        }

        return true;
    }

    public function __call($name, $arguments)
    {
        return $this;
    }
}
