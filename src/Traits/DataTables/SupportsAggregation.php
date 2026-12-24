<?php

namespace TeamNiftyGmbH\DataTable\Traits\DataTables;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use TeamNiftyGmbH\DataTable\ModelInfo\Attribute;

trait SupportsAggregation
{
    public array $aggregatable = ['*'];

    public array $aggregatableCols = [
        'sum' => [],
        'avg' => [],
        'min' => [],
        'max' => [],
        'count' => [],
    ];

    protected array $aggregatableRelationCols = [];

    public function applyAggregations(): void
    {
        $allAggregatedCols = collect($this->aggregatableCols)->flatten()->unique()->values()->toArray();
        $missing = array_diff($allAggregatedCols, $this->enabledCols);

        if (! empty($missing)) {
            $this->enabledCols = array_values(array_unique(array_merge($this->enabledCols, $missing)));
            $this->colLabels = $this->getColLabels();
        }

        $this->cacheState();
        $this->loadData();
    }

    protected function getAggregatable(): array
    {
        return once(function () {
            $foreignKeys = Cache::remember(
                'foreign-keys:' . $this->modelTable,
                86400,
                fn () => array_filter(
                    Schema::getColumnListing($this->modelTable),
                    fn (string $col) => str_ends_with($col, '_id') || str_ends_with($col, '_by')
                ),
            );

            return $this->aggregatable === ['*']
                ? $this->getTableFields()
                    ->filter(function (Attribute $attribute) use ($foreignKeys) {
                        return (in_array($attribute->phpType, ['int', 'float'])
                                || Str::contains($attribute->type, ['decimal', 'float', 'double', 'bigint']))
                            && ! in_array($attribute->name, $foreignKeys)
                            && ! $attribute->virtual
                            && ! $attribute->appended
                            && ! $attribute->hidden
                            && $attribute->name !== $this->modelKeyName;
                    })
                    ->pluck('name')
                    ->toArray()
                : $this->aggregatable;
        });
    }

    protected function getAggregatableRelationCols(): array
    {
        return [];
    }

    protected function getAggregate(Builder $builder): array
    {
        $entries = $this->aggregateEntries();

        // several aggregates read the same rows, so one statement can return them all
        if (count($entries) > 1 && ! is_null($aggregates = $this->getAggregatesInOneQuery($builder, $entries))) {
            return $aggregates;
        }

        $aggregates = [];
        foreach ($entries as [$type, $column, $qualifiedColumn]) {
            try {
                $aggregates[$type][$column] = $builder->{$type}($qualifiedColumn);
            } catch (QueryException $e) {
                $this->toast()->error($e->getMessage())->send();

                continue;
            }
        }

        return $aggregates;
    }

    /**
     * The aggregates the user picked for enabled columns.
     *
     * @return array<int, array{0: string, 1: string, 2: string}> type, column, qualified column
     */
    private function aggregateEntries(): array
    {
        $entries = [];
        foreach ($this->aggregatableCols as $type => $columns) {
            if (! in_array($type, ['sum', 'avg', 'min', 'max', 'count'])) {
                continue;
            }

            if (! is_array($columns)) {
                $columns = [$columns];
            }

            foreach ($columns as $column) {
                if (! in_array($column, $this->enabledCols)) {
                    continue;
                }

                $entries[] = [
                    $type,
                    $column,
                    str_contains($column, '.') ? $column : $this->modelTable . '.' . $column,
                ];
            }
        }

        return $entries;
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: string}>  $entries
     * @return array<int, string>
     */
    private function aggregateSelects(Builder $builder, array $entries): array
    {
        $grammar = $builder->getQuery()->getGrammar();

        return array_map(
            fn (array $entry, int $index): string => $entry[0] . '(' . $grammar->wrap($entry[2]) . ') as '
                . $grammar->wrap('tdt_aggregate_' . $index),
            $entries,
            array_keys($entries)
        );
    }

    /**
     * Whether the aggregates of a query can be selected next to each other: a query
     * that groups, filters on its select list or is distinct needs its own columns.
     */
    private function canAggregateInOneQuery(Builder $builder): bool
    {
        $base = $builder->getQuery();

        return ! $base->groups && ! $base->havings && ! $base->unions && ! $base->distinct;
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: string}>  $entries
     * @return array<string, array<string, mixed>>|null null when the query has to be asked per aggregate
     */
    private function getAggregatesInOneQuery(Builder $builder, array $entries): ?array
    {
        if (! $this->canAggregateInOneQuery($builder)) {
            return null;
        }

        $query = $builder->toBase()
            ->cloneWithout(['columns', 'orders', 'limit', 'offset'])
            ->cloneWithoutBindings(['select', 'order']);

        foreach ($this->aggregateSelects($builder, $entries) as $select) {
            $query->selectRaw($select);
        }

        try {
            $row = $query->first();
        } catch (QueryException) {
            // asked one by one, the aggregates that work still come through
            return null;
        }

        return $this->readAggregates($entries, (array) $row);
    }

    /**
     * Read the aggregates off a row, with the results the single aggregate methods return.
     *
     * @param  array<int, array{0: string, 1: string, 2: string}>  $entries
     * @return array<string, array<string, mixed>>
     */
    private function readAggregates(array $entries, array $row): array
    {
        $aggregates = [];
        foreach ($entries as $index => [$type, $column]) {
            $value = $row['tdt_aggregate_' . $index] ?? null;

            $aggregates[$type][$column] = match ($type) {
                'sum' => $value ?: 0,
                'count' => (int) $value,
                default => $value,
            };
        }

        return $aggregates;
    }
}
