<?php

namespace TeamNiftyGmbH\DataTable\Traits\DataTables;

use BadMethodCallException;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Laravel\Scout\Searchable;
use TeamNiftyGmbH\DataTable\Contracts\InteractsWithDataTables;
use TeamNiftyGmbH\DataTable\Formatters\ArrayFormatter;
use TeamNiftyGmbH\DataTable\Formatters\FormatterRegistry;
use TeamNiftyGmbH\DataTable\Formatters\StringFormatter;
use TeamNiftyGmbH\DataTable\Helpers\SchemaInfo;
use TeamNiftyGmbH\DataTable\Helpers\SessionFilter;
use Throwable;

trait BuildsQueries
{
    /** @internal Set while a row already shown as a hit is read again, which needs no engine */
    protected bool $searchesWithoutEngine = false;

    /** @internal Set for the one addFilter() call that receives a filter parseFilter() already converted */
    private bool $filterIsParsed = false;

    /**
     * Apply server-side formatting to enabled columns using the FormatterRegistry.
     *
     * Wraps formatted values as ['raw' => mixed, 'display' => string].
     * Plain values that don't need formatting remain unwrapped for smaller payloads.
     */
    /** @internal Resolved formatters cache — built once per loadData(), reused for all rows */
    private ?array $resolvedFormatters = null;

    /**
     * Add a single filter to the query.
     */
    protected function addFilter(Builder $query, string|int $type, array|string $filter): void
    {
        $parsed = $this->filterIsParsed;
        $this->filterIsParsed = false;

        // Handle simple key-value filters like ['column_name' => 'value']
        if (is_string($filter)) {
            $filter = [
                'column' => (string) $type,
                'operator' => '=',
                'value' => $filter,
            ];
            $type = 0;
        }

        if (in_array($filter['column'] ?? false, $this->aggregatableRelationCols)) {
            $this->aggregatableRelationCols[$filter['column']] = $filter;

            return;
        }

        if (! $parsed) {
            $filter = $this->parseFilter($filter);
        }

        // Count columns (verified in constructWith) → has() / doesntHave() query
        if (! is_string($type) && $this->isCountColumn($filter['column'] ?? '')) {
            $relationName = Str::camel(Str::beforeLast($filter['column'], '_count'));
            $operator = $filter['operator'] ?? '=';
            $value = $filter['value'] ?? 0;

            // A number typed without an operator arrives as like '%3%' and means that count.
            if ($operator === 'like') {
                $operator = '=';
                $value = trim((string) $value, '%');
            }

            if (! in_array($operator, ['=', '!=', '<', '<=', '>', '>='], true) || is_array($value)) {
                return;
            }

            $value = (int) $value;

            try {
                if ($value === 0 && $operator === '=') {
                    $query->doesntHave($relationName);
                } elseif ($value === 0 && $operator === '<=') {
                    $query->doesntHave($relationName);
                } else {
                    $query->has($relationName, $operator, $value);
                }
            } catch (Throwable) {
                // Invalid relation — skip
            }

            return;
        }

        if (! is_string($type)) {
            $filter = array_is_list($filter) ? [$filter] : $filter;
            $target = explode('.', $filter['column']);

            $column = array_pop($target);
            $relation = implode('.', $target);
            if ($relation) {
                $filter['column'] = $column;
                $filter['relation'] = Str::camel($relation);

                $negatedRelationOperators = [
                    '!=' => '=',
                    'not like' => 'like',
                    'not in' => 'in',
                    'does not contain' => 'contains',
                ];

                if ($filter['value'] === '%*%') {
                    $this->applyFilterWhereHas($query, $filter['relation']);
                } elseif ($filter['value'] === '%!*%') {
                    $this->applyFilterWhereDoesntHave($query, $filter['relation']);
                } elseif (($filter['operator'] ?? null) === 'is null') {
                    // A missing relation has no row to test, so a plain whereHas would drop
                    // exactly the records this filter looks for.
                    try {
                        $query->where(function (Builder $subQuery) use ($type, $filter): void {
                            $relation = $filter['relation'];
                            unset($filter['relation']);

                            $subQuery->whereDoesntHave($relation)
                                ->orWhereHas($relation, function (Builder $relationQuery) use ($type, $filter) {
                                    $this->addParsedFilter($relationQuery, $type, $filter);

                                    return $relationQuery;
                                });
                        });
                    } catch (BadMethodCallException) {
                        // Relation does not exist on model — skip this filter
                    }
                } elseif (array_key_exists($filter['operator'] ?? '', $negatedRelationOperators)) {
                    $filter['operator'] = $negatedRelationOperators[$filter['operator']];

                    try {
                        $query->whereDoesntHave($filter['relation'], function (Builder $subQuery) use ($type, $filter) {
                            unset($filter['relation']);
                            $this->addParsedFilter($subQuery, $type, $filter);

                            return $subQuery;
                        });
                    } catch (BadMethodCallException) {
                        // Relation does not exist on model — skip this filter
                    }
                } else {
                    try {
                        $query->whereHas($filter['relation'], function (Builder $subQuery) use ($type, $filter) {
                            $values = $this->foldedFilterValues($filter);
                            unset($filter['relation']);

                            if ($values === null) {
                                $this->addParsedFilter($subQuery, $type, $filter);

                                return $subQuery;
                            }

                            $subQuery->where(function (Builder $anyValue) use ($type, $filter, $values): void {
                                foreach ($values as $value) {
                                    $anyValue->orWhere(function (Builder $oneValue) use ($type, $filter, $value): void {
                                        $this->addParsedFilter($oneValue, $type, ['value' => $value] + $filter);
                                    });
                                }
                            });

                            return $subQuery;
                        });
                    } catch (BadMethodCallException) {
                        // Relation does not exist on model — skip this filter
                    }
                }
            } elseif (in_array($filter['operator'], ['is null', 'is not null'])) {
                // Qualify so the column stays unambiguous inside relation subqueries that join
                $filter['column'] = $query->qualifyColumn($filter['column']);
                $this->applyFilterWhereNull($query, $filter);
            } else {
                $filter['column'] = $query->qualifyColumn($filter['column']);

                try {
                    if ($filter['operator'] === 'between') {
                        if (is_array($filter['value']) && count($filter['value']) === 2) {
                            if (
                                is_numeric($filter['value'][0])
                                && is_numeric($filter['value'][1])
                                && $this->isStringColumn($query, $filter['column'])
                            ) {
                                $query->whereRaw(
                                    $this->numericColumnExpression($query, $filter['column']) . ' between ? and ?',
                                    [$filter['value'][0], $filter['value'][1]]
                                );
                            } else {
                                $query->whereBetween($filter['column'], $filter['value']);
                            }
                        }
                    } elseif (in_array($filter['operator'], ['starts with', 'ends with', 'contains', 'does not contain'])) {
                        $value = $filter['value'] ?? '';
                        $likeOperator = $filter['operator'] === 'does not contain' ? 'not like' : 'like';
                        $pattern = match ($filter['operator']) {
                            'starts with' => $value . '%',
                            'ends with' => '%' . $value,
                            'contains', 'does not contain' => '%' . $value . '%',
                        };
                        $query->where($filter['column'], $likeOperator, $pattern);
                    } elseif (in_array($filter['operator'], ['in', 'not in'])) {
                        $values = array_map('trim', explode(',', $filter['value'] ?? ''));
                        if ($filter['operator'] === 'in') {
                            $query->whereIn($filter['column'], $values);
                        } else {
                            $query->whereNotIn($filter['column'], $values);
                        }
                    } else {
                        $column = $filter['column'] ?? null;
                        $operator = $filter['operator'] ?? null;
                        $value = $filter['value'] ?? null;

                        if (
                            $column
                            && in_array(strtolower((string) $operator), $query->toBase()->operators, true)
                            && ($value !== null && $value !== '')
                        ) {
                            if (
                                in_array($operator, ['<', '<=', '>', '>='])
                                && is_numeric($value)
                                && $this->isStringColumn($query, $column)
                            ) {
                                $query->whereRaw(
                                    $this->numericColumnExpression($query, $column) . ' ' . $operator . ' ?',
                                    [$value]
                                );
                            } else {
                                $query->where($column, $operator, $value);
                            }
                        }
                    }
                } catch (Throwable) {
                    // Invalid filter value — skip silently
                }
            }

            return;
        }

        $method = $this->getFilterMethodName($type);
        if (method_exists($this, $method)) {
            $this->{$method}($query, $filter);
        }
    }

    protected function allowSoftDeletes(): bool
    {
        return Cache::memo()->rememberForever(
            'dt:soft-deletes:' . $this->getModel(),
            fn () => in_array(
                SoftDeletes::class,
                class_uses_recursive($this->getModel())
            )
        );
    }

    /**
     * Apply the resolved eager loads, capping to-many relation columns to a configurable
     * number of records per parent so a single row can never pull thousands of related
     * records into memory and exhaust the worker.
     *
     * @param  array<int, string>  $with  list of "relation:col1,col2" eager-load strings
     */
    protected function applyEagerLoadsWithRelationLimit(Builder $query, array $with): void
    {
        $cap = (int) config('tall-datatables.max_relation_column_values', 50);

        foreach ($with as $eagerLoad) {
            [$path, $columns] = array_pad(explode(':', $eagerLoad, 2), 2, null);

            if ($cap <= 0 || ! $this->relationPathIsToMany($path)) {
                $query->with($eagerLoad);

                continue;
            }

            $select = $columns !== null && $columns !== '*'
                ? array_values(array_filter(explode(',', $columns)))
                : null;

            $query->with([$path => function ($relationQuery) use ($select, $cap): void {
                if ($select) {
                    // Only BelongsToMany joins a pivot table, so a bare column like `id`
                    // becomes ambiguous there — qualify it exactly like Laravel does.
                    $relationQuery->select(
                        $relationQuery instanceof BelongsToMany
                            ? $relationQuery->getRelated()->qualifyColumns($select)
                            : $select
                    );
                }

                $relationQuery->limit($cap);
            }]);
        }
    }

    protected function applyFormatters(array &$itemArray, Model $item, array $context): void
    {
        $formatters = $this->getResolvedFormatters($item);

        $context['_dbTimezone'] = $this->getDatabaseTimezone();
        $context['_displayTimezone'] = $this->getDisplayTimezone();

        $appendKeys = collect([
            $this->getLeftAppends(),
            $this->getRightAppends(),
            $this->getTopAppends(),
            $this->getBottomAppends(),
        ])
            ->flatMap(fn (array $appends) => collect($appends)->flatMap(
                fn ($keys) => Arr::wrap($keys)
            ))
            ->unique()
            ->all();

        $colsToFormat = array_unique(array_merge($this->enabledCols, $appendKeys));

        foreach ($colsToFormat as $col) {
            if (! array_key_exists($col, $itemArray)) {
                continue;
            }

            $raw = $itemArray[$col];

            // Skip columns that already have a display value (e.g. from trait augmentation hooks)
            if (is_array($raw) && isset($raw['display'])) {
                continue;
            }

            // Preserve HtmlString values — they contain intentional, safe HTML
            if ($raw instanceof HtmlString) {
                $itemArray[$col] = ['raw' => strip_tags($raw->toHtml()), 'display' => $raw->toHtml()];

                continue;
            }

            $formatter = $formatters[$col] ?? null;

            if (! $formatter) {
                continue;
            }

            // A column reached through a to-many relation holds one value per related
            // row. Only an ArrayFormatter reads an array, every other formatter
            // formats the elements one by one.
            if (is_array($raw) && ! $formatter instanceof ArrayFormatter) {
                $formatter = new ArrayFormatter(
                    $formatter instanceof StringFormatter ? null : $formatter
                );
            }

            $display = $formatter->format($raw, $context);
            $rawString = is_null($raw)
                ? ''
                : (is_array($raw) ? json_encode($raw) : (string) $raw);

            if ($display !== e($rawString)) {
                $itemArray[$col] = ['raw' => $raw, 'display' => $display];
            }
        }
    }

    /**
     * Build the base query with filters, sorting, relations and session filters applied.
     */
    protected function buildSearch(bool $unpaginated = false): Builder
    {
        $this->removeHiddenColumns();

        /** @var Model $model */
        $model = $this->getModel();

        foreach ($this->getAggregatableRelationCols() as $aggregatableRelationCol) {
            $this->aggregatableRelationCols[] = $aggregatableRelationCol->alias;
        }

        if ($this->search && method_exists($model, 'search')) {
            try {
                if ($this->searchesWithoutEngine) {
                    $query = $model::query();
                } elseif ($unpaginated) {
                    // The hits beyond the page shown, keys only: 10000 at most, or fewer when the
                    // engine has a lower cap of its own (Meilisearch: maxTotalHits, 1000 by default).
                    $searchResult = $this->getScoutSearch()->getScoutResults(
                        [],
                        min(10000, $this->scoutHitLimit[$this->search] ?? 10000),
                        1
                    );
                    $query = $model::query()->whereKey(data_get($searchResult, 'ids') ?? []);
                    $query->scout_hits = data_get($searchResult, 'hits') ?? [];
                } else {
                    $query = $this->getScoutSearch()
                        ->toEloquentBuilder($this->enabledCols, $this->perPage, $this->page);
                }
            } catch (Throwable) {
                $query = $model::query();
                $this->applyFallbackSearch($query, $this->search);
            }
        } elseif ($this->search) {
            $query = $model::query();
            $this->applyFallbackSearch($query, $this->search);
        } else {
            $query = $model::query();
        }

        if ($this->withSoftDeletes && $this->allowSoftDeletes()) {
            $query->withTrashed();
        }

        $this->applySorting($query);

        // include selected relationships
        [
            $with,
            $select,
            $filterable,
            $this->filterValueLists,
            $this->sortable,
            $formatters,
            $enabledCols,
        ] = $this->constructWith();

        // reads filters of the old format, which needs the value lists
        $this->removeComputedFilters();

        $this->getRelationTableCols();

        $this->enabledCols = $enabledCols;
        $this->unfilterableCols = array_values(array_filter($enabledCols, $this->isComputedColumn(...)));
        $this->formatters = array_merge($formatters, $this->formatters);

        $this->applyEagerLoadsWithRelationLimit($query, $with);
        $query->select(array_merge($select, [$this->modelTable . '.' . $this->modelKeyName]));

        if (! empty($this->withCountRelations)) {
            // The column may spell the relation the way it is declared or in snake case, while
            // withCount would name its result after Str::snake. Naming the aggregate after the
            // column keeps both ends on one key for relations of more than one word.
            $query->withCount(
                array_map(
                    fn (string $relation, string $column): string => $relation . ' as ' . $column,
                    $this->withCountRelations,
                    array_keys($this->withCountRelations)
                )
            );
        }

        $query = $this->getBuilder($query);

        // The rows of a sortable table are stored in the order its builder sorts by, so that
        // order is shown unless the user picked a column. The newest first default only fills in
        // when the builder does not sort at all.
        if ($this->isSortable() && ! $query->getQuery()->orders) {
            $this->applyOrderBy($query, '', false);
        }

        $this->applySessionFilter($query);

        $query = $this->applyFilters($query);

        $this->applyOrderTiebreaker($query);

        return $query;
    }

    protected function getIsSearchable(): bool
    {
        if (! is_null($this->isSearchable)) {
            return $this->isSearchable;
        }

        return Cache::memo()->rememberForever(
            'dt:searchable:' . $this->getModel(),
            fn () => in_array(Searchable::class, class_uses_recursive($this->getModel()))
        );
    }

    /**
     * Count the rows of every lane with one query instead of one per lane. Each lane is
     * compared the way its row query compares it, so the totals stay the same.
     *
     * @return array<int|string, int> empty when the query cannot be counted this way
     */
    protected function getKanbanLaneTotals(Builder $query, string $kanbanColumn, array $lanes): array
    {
        $base = (clone $query)->reorder()->toBase();

        // these read the select list, which the count replaces
        if (! $lanes || $base->groups || $base->havings || $base->unions || $base->distinct) {
            return [];
        }

        $column = $base->getGrammar()->wrap($kanbanColumn);
        $lanes = array_values($lanes);

        $base->columns = null;
        $base->bindings['select'] = [];

        foreach ($lanes as $index => $lane) {
            $base->selectRaw('sum(case when ' . $column . ' = ? then 1 else 0 end) as lane_' . $index, [$lane]);
        }

        try {
            $row = (array) $base->first();
        } catch (QueryException) {
            return [];
        }

        $totals = [];
        foreach ($lanes as $index => $lane) {
            $totals[$lane] = (int) ($row['lane_' . $index] ?? 0);
        }

        return $totals;
    }

    protected function getPaginator(LengthAwarePaginator $paginator): LengthAwarePaginator
    {
        return $paginator;
    }

    protected function getRequiredCols(): array
    {
        return [];
    }

    /**
     * Build the formatter map once, then reuse for all rows.
     */
    protected function getResolvedFormatters(Model $item): array
    {
        if ($this->resolvedFormatters !== null) {
            return $this->resolvedFormatters;
        }

        $registry = app(FormatterRegistry::class);
        $customFormatters = $this->getFormatters();
        $modelCasts = $item->getCasts();
        $this->resolvedFormatters = [];

        $appendKeys = collect([
            $this->getLeftAppends(),
            $this->getRightAppends(),
            $this->getTopAppends(),
            $this->getBottomAppends(),
        ])
            ->flatMap(fn (array $appends) => collect($appends)->flatMap(
                fn ($keys) => Arr::wrap($keys)
            ))
            ->unique()
            ->all();

        $colsToResolve = array_unique(array_merge($this->enabledCols, $appendKeys));

        foreach ($colsToResolve as $col) {
            $baseCol = str_contains($col, '.') ? last(explode('.', $col)) : $col;

            if (isset($customFormatters[$col]) && is_string($customFormatters[$col])) {
                $this->resolvedFormatters[$col] = $registry->resolve($customFormatters[$col]);
            } elseif (isset($customFormatters[$col]) && is_array($customFormatters[$col])) {
                $formatterName = $customFormatters[$col][0] ?? 'string';
                $formatterOptions = $customFormatters[$col][1] ?? [];
                $this->resolvedFormatters[$col] = $registry->resolveWithOptions($formatterName, $formatterOptions);
            } else {
                $casts = str_contains($col, '.')
                    ? $this->resolveCastsForColumn($item, $col)
                    : $modelCasts;

                $castValue = $casts[$baseCol] ?? null;

                if (is_array($castValue) && count($castValue) >= 1) {
                    $this->resolvedFormatters[$col] = $registry->resolveWithOptions($castValue[0] ?? 'string', $castValue[1] ?? []);
                } else {
                    $stringCasts = array_filter($casts, 'is_string');
                    $this->resolvedFormatters[$col] = $registry->resolveForColumn($baseCol, $stringCasts);
                }
            }
        }

        return $this->resolvedFormatters;
    }

    /**
     * Execute the query and return paginated results.
     */
    protected function getResultFromQuery(Builder $query): LengthAwarePaginator|Collection|array
    {
        try {
            if ($this->activeLayout === 'kanban') {
                $kanbanColumn = $this->kanbanColumn();
                $perLane = $this->kanbanPerLane();
                $lanes = array_keys($this->resolveKanbanLanes());

                $allItems = collect();
                $existingMeta = $this->kanbanLaneMeta;

                $laneTotals = $this->getKanbanLaneTotals($query, $kanbanColumn, $lanes);

                foreach ($lanes as $lane) {
                    $laneLimit = min((int) ($existingMeta[$lane]['loaded'] ?? $perLane), $this->maxPerPage());
                    $laneQuery = clone $query;
                    $laneItems = $laneQuery->where($kanbanColumn, $lane)->limit($laneLimit)->get();
                    $laneTotal = $laneTotals[$lane]
                        ?? (clone $query)->where($kanbanColumn, $lane)->count();

                    $allItems = $allItems->merge($laneItems);
                    $this->kanbanLaneMeta[$lane] = [
                        'loaded' => $laneItems->count(),
                        'total' => $laneTotal,
                        'has_more' => $laneItems->count() < $laneTotal,
                    ];
                }

                $result = new LengthAwarePaginator(
                    $allItems,
                    $allItems->count(),
                    $allItems->count() ?: 1,
                    1,
                );
            } elseif (property_exists($query, 'scout_pagination')) {
                $result = $this->paginateScoutHits($query);
            } else {
                $result = $query->paginate(
                    perPage: $this->perPage,
                    page: (int) $this->page
                );
            }
        } catch (QueryException $e) {
            // The user only learns that loading failed, the details go to the log.
            report($e);
            $this->toast()->error(__('The data could not be loaded.'))->send();

            return ['error' => config('app.debug') ? $e->getMessage() : true];
        }
        $result = $this->getPaginator($result);
        $resultCollection = $result->getCollection();

        if (property_exists($query, 'hits')) {
            $mapped = $resultCollection->map(
                function (Model $item) use ($query) {
                    $itemArray = $this->itemToArray($item);

                    // Apply Scout highlights without destroying formatters
                    foreach ($this->enabledCols as $key) {
                        // Never wrap the modelKeyName — it's used as scalar (wire:key,
                        // x-sort:item, JS identifiers) and array values break rendering.
                        if ($key === $this->modelKeyName) {
                            continue;
                        }

                        $highlighted = data_get($query->hits, $item->getKey() . '._formatted.' . $key);
                        if ($highlighted === null) {
                            continue;
                        }

                        // If already formatted (has display key), replace the display with highlighted version
                        if (is_array($itemArray[$key] ?? null) && isset($itemArray[$key]['display'])) {
                            continue;
                        }

                        // Wrap highlighted value as display so {!! !!} renders the <mark> tags
                        $raw = $itemArray[$key] ?? $highlighted;
                        $itemArray[$key] = ['raw' => $raw, 'display' => $highlighted];
                    }

                    // Semantic (hybrid) search score, 0..1, only present when the model's
                    // search() requested it. Expose it as a rounded percent for display.
                    $score = data_get($query->hits, $item->getKey() . '._rankingScore');
                    if ($score !== null) {
                        $itemArray['_relevance'] = (int) round($score * 100);
                    }

                    return $itemArray;
                }
            );
        } else {
            $registry = app(FormatterRegistry::class);
            $customFormatters = $this->getFormatters();

            $dbTimezone = $this->getDatabaseTimezone();
            $displayTimezone = $this->getDisplayTimezone();

            $mapped = $resultCollection->map(
                function (Model $item) use ($registry, $customFormatters, $dbTimezone, $displayTimezone) {
                    $itemArray = $this->itemToArray($item);
                    $itemArray['_dbTimezone'] = $dbTimezone;
                    $itemArray['_displayTimezone'] = $displayTimezone;

                    // Re-apply formatters to columns that were added after parent::itemToArray()
                    // (e.g. avatar set in child class override) and not yet formatted
                    foreach ($this->enabledCols as $col) {
                        if (! array_key_exists($col, $itemArray)) {
                            continue;
                        }

                        // Skip already formatted values
                        if (is_array($itemArray[$col]) && isset($itemArray[$col]['display'])) {
                            continue;
                        }

                        // Preserve HtmlString values — they contain intentional, safe HTML
                        if ($itemArray[$col] instanceof HtmlString) {
                            $itemArray[$col] = ['raw' => strip_tags($itemArray[$col]->toHtml()), 'display' => $itemArray[$col]->toHtml()];

                            continue;
                        }

                        $raw = $itemArray[$col];

                        if (isset($customFormatters[$col])) {
                            $formatter = is_string($customFormatters[$col])
                                ? $registry->resolve($customFormatters[$col])
                                : $registry->resolveWithOptions($customFormatters[$col][0] ?? 'string', $customFormatters[$col][1] ?? []);

                            $display = $formatter->format($raw, $itemArray);
                            $rawString = is_null($raw) ? '' : (is_array($raw) ? json_encode($raw) : (string) $raw);

                            if ($display !== e($rawString)) {
                                $itemArray[$col] = ['raw' => $raw, 'display' => $display];
                            }
                        }
                    }

                    return $itemArray;
                }
            );
        }

        $result->setCollection($mapped);

        return $result;
    }

    protected function getReturnKeys(): array
    {
        return array_filter(array_merge(
            $this->enabledCols,
            [$this->modelKeyName, 'href'],
            $this->withSoftDeletes ? ['deleted_at'] : []
        ));
    }

    protected function getScoutSearch(): \Laravel\Scout\Builder
    {
        return $this->getModel()::search($this->search);
    }

    /**
     * Serializing a model walks every attribute and every loaded relation through the
     * cast pipeline, and a table discards almost all of it again: ten columns out of a
     * tree of several hundred attributes. Restricting visibility first leaves the same
     * pipeline in charge of casts, accessors and date formatting, it just stops asking
     * for values no column, formatter or append ever reads.
     *
     * Relations are serialized under their snake case name but filtered under the name
     * they were loaded with, so both spellings belong in the set.
     *
     * A relation that was eager loaded belongs in it too, even when no column names
     * it: getBuilder() pulling in ->with('currency') is a statement that the row needs
     * that relation, and formatters read it off the serialized array.
     */
    protected function getSerializableKeys(Model $item): array
    {
        $segments = array_map(
            fn (string $key): string => Str::before($key, '.'),
            array_merge(
                $this->getReturnKeys(),
                $this->enabledCols,
                $this->getAppends(),
                array_keys($item->getRelations()),
                Arr::flatten($this->getLeftAppends()),
                Arr::flatten($this->getRightAppends()),
                Arr::flatten($this->getTopAppends()),
                Arr::flatten($this->getBottomAppends()),
            )
        );

        return array_values(
            array_unique(
                array_merge($segments, array_map(fn (string $key): string => Str::camel($key), $segments))
            )
        );
    }

    /**
     * Whether a column of the table itself is no database column: an accessor, a select alias or
     * a value added per row. A where clause cannot reach those, it only answers with an SQL error.
     */
    protected function isComputedColumn(string $column): bool
    {
        // a path into a json column (data->key) is as filterable as the column itself
        $column = Str::before($column, '->');

        if (str_contains($column, '.')
            || in_array($column, array_column($this->getAggregatableRelationCols(), 'alias'), true)
        ) {
            return false;
        }

        $schema = SchemaInfo::forModel($this->getModel());

        if (str_ends_with($column, '_count') && $schema->relation(Str::camel(Str::beforeLast($column, '_count')))) {
            return false;
        }

        return data_get($schema->attribute($column), 'virtual', true);
    }

    protected function isHiddenColumn(string $column): bool
    {
        $model = $this->getModel();
        $segments = explode('.', $column);
        $attribute = array_pop($segments);

        foreach ($segments as $segment) {
            // Columns are written snake case (post_user.password), relations and their $hidden entries camel case.
            $relation = Str::camel($segment);

            if ($this->isHiddenOn($model, $relation)) {
                return true;
            }

            $model = SchemaInfo::forModel($model)->relation($relation)?->related;

            if (! $model) {
                return false;
            }
        }

        return $this->isHiddenOn($model, $attribute);
    }

    protected function isHiddenOn(string $model, string $attribute): bool
    {
        return in_array(strtolower($attribute), array_map('strtolower', app($model)->getHidden()), true);
    }

    protected function itemToArray($item): array
    {
        if ($appends = $this->getAppends()) {
            $item->append($appends);
        }

        $visible = $item->getVisible();
        $item->setVisible($this->getSerializableKeys($item));

        $rawArray = $item->toArray();

        $item->setVisible($visible);

        $dotted = Arr::dot($rawArray);
        $itemArray = [];
        $returnKeys = $this->getReturnKeys();

        foreach ($dotted as $key => $value) {
            $originalKey = $key;
            $explodedKey = explode('.', $key);
            $key = array_filter($explodedKey, fn ($part) => ! is_numeric($part));
            $key = implode('.', $key);

            $shortenedKey = Str::beforeLast($key, '.');
            if (is_array(data_get($rawArray, Str::beforeLast($originalKey, '.'))) && in_array($shortenedKey, $returnKeys)) {
                $key = $shortenedKey;
            }

            if (! in_array($key, $returnKeys)) {
                continue;
            }

            if (array_key_exists($key, $itemArray)) {
                if (! is_array($itemArray[$key])) {
                    $itemArray[$key] = [$itemArray[$key]];
                }
                $itemArray[$key][] = $value;
            } else {
                $itemArray[$key] = $value;
            }
        }

        $itemArray['href'] = in_array(InteractsWithDataTables::class, class_implements($this->getModel()))
        && ! $this->hasNoRedirect
        && method_exists($item, 'getUrl')
            ? $item->getUrl()
            : null;

        $this->augmentItemArray($itemArray, $item);

        foreach (class_uses_recursive(static::class) as $trait) {
            $method = 'augmentItemArray' . class_basename($trait);
            if (method_exists($this, $method)) {
                $this->$method($itemArray, $item);
            }
        }

        $this->applyFormatters($itemArray, $item, $rawArray);

        return $itemArray;
    }

    /**
     * The engine knows nothing of the scopes and filters of the query, so its page and its
     * total may hold hits the query leaves out. The hits that are left are counted and paged
     * here, in the order of the engine. That covers the hits the engine lists at once, which
     * are 10000 at most and in Meilisearch no more than maxTotalHits (1000 by default).
     */
    protected function paginateScoutHits(Builder $query): LengthAwarePaginator
    {
        $limit = (int) data_get($query->scout_pagination, 'limit');
        $offset = (int) data_get($query->scout_pagination, 'offset');
        $estimatedTotal = (int) data_get($query->scout_pagination, 'estimatedTotalHits');
        $page = intdiv($offset, $limit) + 1;

        $hitCount = count($query->hits ?? []);
        $isHybrid = ! is_null(data_get($query->scout_pagination, 'semanticHitCount'));

        // A hybrid search adds more semantic neighbours the larger the limit is, on the last page
        // too. So the first page settles how many hits the search has.
        if ($isHybrid) {
            $estimatedTotal = max($estimatedTotal, $offset + $hitCount);

            if ($offset > 0) {
                $estimatedTotal = min($estimatedTotal, $this->scoutHitLimit[$this->search] ?? $estimatedTotal);
            }
        }

        $this->scoutHitLimit = $isHybrid ? [$this->search => $estimatedTotal] : [];

        // every hit is on this page, what the query leaves of it is the whole result
        if ($offset === 0 && $estimatedTotal <= $hitCount && ($isHybrid || $hitCount < $limit)) {
            $items = $query->get();

            return new LengthAwarePaginator($items, $items->count(), $limit, $page);
        }

        $allHits = $this->buildSearch(unpaginated: true);

        // an overridden buildSearch() or an engine that stopped answering
        if (is_null($scoutHits = $allHits->scout_hits ?? null)) {
            $items = $query->get();

            return new LengthAwarePaginator(
                $items,
                $this->userFilters
                    ? $query->toBase()->getCountForPagination()
                    : max($estimatedTotal, $items->count()),
                $limit,
                $page
            );
        }

        $remainingKeys = $allHits->clone()
            // a having may read an alias of the select list
            ->when(
                ! $allHits->getQuery()->havings,
                fn (Builder $builder): Builder => $builder->select($this->modelTable . '.' . $this->modelKeyName)
            )
            ->reorder()
            ->toBase()
            ->pluck($this->modelKeyName)
            ->all();
        $rankedKeys = array_values(array_intersect(array_keys($scoutHits), $remainingKeys));

        // nothing is left out, so the page of the engine is the page to show
        if (count($rankedKeys) === count($scoutHits) && (! $isHybrid || $offset + $hitCount <= $estimatedTotal)) {
            return new LengthAwarePaginator(
                $query->get(),
                max($estimatedTotal, count($rankedKeys)),
                $limit,
                $page
            );
        }

        $pageKeys = array_slice($rankedKeys, $offset, $limit);
        $ranks = array_flip($pageKeys);

        // Highlights only come with a page of the engine, so the pages that hold the rows shown
        // are read as well. Five at most, rows further back are shown without highlights.
        $engineRanks = array_flip(array_keys($scoutHits));
        $highlightedHits = collect($pageKeys)
            ->diff(array_keys($query->hits ?? []))
            ->map(fn (int|string $key): int => intdiv($engineRanks[$key], $limit) + 1)
            ->unique()
            ->take(5)
            ->map(fn (int $enginePage): array => rescue(
                fn (): array => data_get(
                    $this->getScoutSearch()->getScoutResults($this->enabledCols, $limit, $enginePage),
                    'hits'
                ) ?? [],
                []
            ));

        $query->hits = array_replace(Arr::only($scoutHits, $pageKeys), $query->hits ?? [], ...$highlightedHits);

        return new LengthAwarePaginator(
            $allHits->whereKey($pageKeys)
                ->get()
                ->sortBy(fn (Model $item): int => $ranks[$item->getKey()])
                ->values(),
            count($rankedKeys),
            $limit,
            $page
        );
    }

    /**
     * Parse a filter array, handling date conversion and calculations.
     */
    protected function parseFilter(array $filter): array
    {
        $filter = Arr::only($filter, ['column', 'operator', 'value', 'relation']);

        if (! array_key_exists('value', $filter)) {
            return $filter;
        }

        $filter['value'] = is_array($filter['value']) ? $filter['value'] : [$filter['value']];

        $column = $filter['column'] ?? '';

        $displayTz = $this->getDisplayTimezone();
        $dbTz = $this->getDatabaseTimezone();

        // A day given without a time stands for the whole day on a date column: as an upper
        // bound it reaches to its last second, and asked for with '=' it becomes a range.
        $operator = $filter['operator'] ?? '=';
        $spansDays = $this->isDateColumn($column) && in_array($operator, ['=', '<=', 'between'], true);
        $dayEnd = null;

        $filter['value'] = collect($filter['value'])
            ->map(function ($value, $index) use ($column, $displayTz, $dbTz, $operator, $spansDays, &$dayEnd) {
                $dayOnly = function (Carbon $day) use ($index, $dbTz, $operator, $spansDays, &$dayEnd): string {
                    $dayEnd = $day->copy()->endOfDay()->setTimezone($dbTz)->format('Y-m-d H:i:s');

                    if ($spansDays && ($operator === '<=' || ($operator === 'between' && $index === 1))) {
                        return $dayEnd;
                    }

                    return $day->startOfDay()->setTimezone($dbTz)->format('Y-m-d H:i:s');
                };

                if (is_string($value) && ! is_numeric($value)) {
                    $dateFormats = ['d.m.Y', 'd/m/Y', 'm/d/Y', 'Y-m-d'];
                    $dateTimeFormats = ['d.m.Y H:i', 'd/m/Y H:i', 'Y-m-d H:i:s', 'd.m.Y H:i:s', 'd/m/Y H:i:s'];

                    foreach ($dateFormats as $format) {
                        try {
                            return $dayOnly(Carbon::createFromFormat($format, $value, $displayTz));
                        } catch (InvalidFormatException) {
                            continue;
                        }
                    }

                    foreach ($dateTimeFormats as $format) {
                        try {
                            $date = Carbon::createFromFormat($format, $value, $displayTz)
                                ->setTimezone($dbTz);

                            return $date->format('Y-m-d H:i:s');
                        } catch (InvalidFormatException) {
                            continue;
                        }
                    }

                    // Only attempt permissive Carbon::parse() on date-type columns
                    // to avoid converting words like "january" or "yesterday" to dates
                    if ($this->isDateColumn($column)) {
                        try {
                            $date = Carbon::parse($value, $displayTz);

                            $hasTime = preg_match('/\d{1,2}:\d{2}/', $value);

                            if (! $hasTime) {
                                return $dayOnly($date);
                            }

                            return $date->setTimezone($dbTz)->format('Y-m-d H:i:s');
                        } catch (InvalidFormatException) {
                        }
                    }
                }

                return is_numeric($value) ? (float) $value : $value;
            })
            ->map(function ($value) {
                if (! ($value['calculation'] ?? false)) {
                    return $value;
                }

                $functionPrefix = $value['calculation']['operator'] === '-' ? 'sub' : 'add';
                $functionSuffix = ucfirst($value['calculation']['unit']);

                // One month back from the 31st must not run over into the following month,
                // the same goes for quarters and years.
                if (in_array(Str::singular(strtolower($functionSuffix)), ['month', 'quarter', 'year'])) {
                    $functionSuffix .= 'NoOverflow';
                }

                if (
                    array_key_exists('is_start_of', $value['calculation'])
                    && is_numeric($value['calculation']['is_start_of'])
                ) {
                    $functionStartOfPrefix = $value['calculation']['is_start_of'] ? 'startOf' : 'endOf';
                    $functionStartOfSuffix = ucfirst($value['calculation']['start_of']);

                    return [
                        now()
                            ->{$functionPrefix . $functionSuffix}($value['calculation']['value'])
                            ->{$functionStartOfPrefix . $functionStartOfSuffix}(),
                    ];
                } else {
                    return [
                        now()
                            ->{$functionPrefix . $functionSuffix}($value['calculation']['value']),
                    ];
                }
            })
            ->all();

        if ($spansDays && $operator === '=' && $dayEnd && count($filter['value']) === 1) {
            $filter['operator'] = 'between';
            $filter['value'][] = $dayEnd;
        }

        $filter['value'] = count($filter['value']) === 1
            ? $filter['value'][0]
            : $filter['value'];

        return $filter;
    }

    /**
     * Determine whether the leaf relation of a (possibly nested) eager-load path is a
     * to-many relation, i.e. one that can return an unbounded number of records per parent.
     */
    protected function relationPathIsToMany(string $path): bool
    {
        $model = app($this->getModel());
        $relation = null;

        foreach (explode('.', $path) as $segment) {
            try {
                $relation = $model->{Str::camel($segment)}();
                $model = $relation->getRelated();
            } catch (Throwable) {
                return false;
            }
        }

        return $relation instanceof HasMany
            || $relation instanceof HasManyThrough
            || $relation instanceof BelongsToMany
            || $relation instanceof MorphMany
            || $relation instanceof MorphToMany;
    }

    /**
     * Drops filters on computed columns and names those columns. The rows then no longer match what
     * was saved, so the user has to hear about it.
     */
    protected function removeComputedFilters(): void
    {
        $columns = [];
        $this->userFilters = $this->migrateFilterFormat($this->userFilters);

        foreach ($this->userFilters as $groupIndex => $group) {
            if (! is_array($group)) {
                continue;
            }

            foreach ($group as $index => $filter) {
                // a group may also hold plain column => value pairs
                $column = is_array($filter) ? data_get($filter, 'column') : $index;

                if (is_string($column) && $this->isComputedColumn($column)) {
                    $columns[] = $column;
                    unset(
                        $this->userFilters[$groupIndex][$index],
                        $this->textFilters[$groupIndex][$column],
                        // the old format has no groups
                        $this->textFilters[$column]
                    );
                }
            }

            $this->userFilters[$groupIndex] = array_is_list($group)
                ? array_values($this->userFilters[$groupIndex])
                : $this->userFilters[$groupIndex];
        }

        if ($columns === []) {
            return;
        }

        $this->userFilters = array_filter($this->userFilters);

        // both are matched by row, so a dropped row has to go from both
        if (array_filter($this->textFilters, is_array(...))) {
            $textFilters = [];

            foreach (array_keys($this->userFilters) as $row => $groupIndex) {
                if ($this->textFilters[$groupIndex] ?? []) {
                    $textFilters[$row] = $this->textFilters[$groupIndex];
                }
            }

            $this->textFilters = $textFilters;
        }

        $this->userFilters = array_values($this->userFilters);
        $labels = $this->getColLabels();

        $this->toast()
            ->warning(__('This column cannot be filtered, its filter was removed: :columns', [
                'columns' => implode(', ', array_map(
                    fn (string $column): string => $labels[$column] ?? __(Str::headline($column)),
                    array_unique($columns)
                )),
            ]))
            ->send();
    }

    protected function removeHiddenColumns(): void
    {
        $isVisible = fn (mixed $column): bool => ! is_string($column) || ! $this->isHiddenColumn($column);

        $this->enabledCols = array_values(array_filter($this->enabledCols, $isVisible));
        $this->aggregatableCols = array_map(
            fn (array|string $columns): array => array_values(array_filter(Arr::wrap($columns), $isVisible)),
            $this->aggregatableCols
        );
        $this->userFilters = $this->withoutHiddenFilters($this->userFilters);
        $this->userMultiSort = array_values(
            array_filter($this->userMultiSort, fn (mixed $sort): bool => $isVisible(data_get($sort, 'column')))
        );

        if (! $isVisible($this->userOrderBy)) {
            $this->userOrderBy = '';
        }

        if (! $isVisible($this->groupBy)) {
            $this->groupBy = null;
        }
    }

    protected function withoutHiddenFilters(array $filters): array
    {
        foreach ($filters as $key => $filter) {
            $column = match (true) {
                is_array($filter) && array_key_exists('column', $filter) => $filter['column'],
                is_string($key) && ! is_array($filter) => $key,
                default => null,
            };

            if (is_string($column) && $this->isHiddenColumn($column)) {
                unset($filters[$key]);
            } elseif (is_array($filter) && is_null($column)) {
                $filters[$key] = $this->withoutHiddenFilters($filter);
            }
        }

        return $filters;
    }

    /**
     * Add a filter to a relation subquery. Its values went through parseFilter() with the
     * relation column already, a second pass would shift dates between the timezones again.
     */
    private function addParsedFilter(Builder $query, string|int $type, array $filter): void
    {
        $this->filterIsParsed = true;
        $this->addFilter($query, $type, $filter);
    }

    private function applyFallbackSearch(Builder $query, string $search): void
    {
        $schema = SchemaInfo::forModel($this->getModel());

        $query->where(function (Builder $q) use ($search, $schema): void {
            foreach ($this->enabledCols as $col) {
                // accessors and relation counts are no columns of the table
                if (
                    $this->isComputedColumn($col)
                    || (str_ends_with($col, '_count') && $schema->relation(Str::camel(Str::beforeLast($col, '_count'))))
                ) {
                    continue;
                }

                if (str_contains($col, '.')) {
                    $parts = explode('.', $col);
                    $column = array_pop($parts);
                    $relation = implode('.', array_map(fn ($p) => Str::camel($p), $parts));

                    $q->orWhereHas($relation, fn (Builder $sub) => $sub->where($column, 'like', '%' . $search . '%'));
                } else {
                    $q->orWhere($col, 'like', '%' . $search . '%');
                }
            }
        });
    }

    private function applyFilters(Builder $builder): Builder
    {
        // add fixed filters
        foreach ($this->filters as $type => $filter) {
            if (! is_string($type)) {
                if (($filter['operator'] ?? false) && in_array($filter['operator'], ['is null', 'is not null'])) {
                    $builder->whereNull(columns: $filter['column'], not: $filter['operator'] === 'is not null');
                } else {
                    $builder->where([array_values($filter)]);
                }

                continue;
            }

            $method = $this->getFilterMethodName($type);
            if (method_exists($this, $method)) {
                $this->{$method}($builder, $filter);
            }
        }

        // Unified filter application — all groups in one format
        // Filters within a group are AND, groups are OR with each other
        if (! empty($this->userFilters)) {
            // Migrate old format if needed
            $filters = $this->collapseOrGroupsOnSameRelationColumn(
                $this->migrateFilterFormat($this->userFilters)
            );

            $builder->where(function ($query) use ($filters): void {
                foreach (array_values($filters) as $index => $orFilter) {
                    if (! is_array($orFilter)) {
                        continue;
                    }

                    $query->where(function (Builder $query) use ($orFilter): void {
                        foreach ($orFilter as $type => $filter) {
                            $this->addFilter($query, $type, $filter);
                        }
                    }, boolean: $index > 0 ? 'or' : 'and');
                }
            });
        }

        // add aggregatable relations
        foreach ($this->getAggregatableRelationCols() as $aggregatableRelationCol) {
            $builder->withAggregate(
                $aggregatableRelationCol->relation,
                $aggregatableRelationCol->column,
                $aggregatableRelationCol->function
            );
        }

        foreach ($this->aggregatableRelationCols as $index => $aggregatableRelationCol) {
            if (is_int($index)) {
                continue;
            }

            $filter = $this->parseFilter($aggregatableRelationCol);

            if ($filter['operator'] === 'between' && is_array($filter['value'])) {
                $builder->havingBetween($filter['column'], $filter['value']);

                continue;
            }

            $builder->having($filter['column'], $filter['operator'], $filter['value']);
        }

        return $builder;
    }

    private function applyFilterWhere(Builder $builder, array $filter): Builder
    {
        return $builder->where($filter);
    }

    private function applyFilterWhereDoesntHave(Builder $builder, string $relation): Builder
    {
        try {
            return $builder->whereDoesntHave(Str::camel($relation));
        } catch (BadMethodCallException) {
            return $builder;
        }
    }

    private function applyFilterWhereHas(Builder $builder, string $relation): Builder
    {
        try {
            return $builder->whereHas(Str::camel($relation));
        } catch (BadMethodCallException) {
            return $builder;
        }
    }

    private function applyFilterWhereIn(Builder $builder, array $filter): Builder
    {
        return $builder->whereIn($filter[0], $filter[1]);
    }

    private function applyFilterWhereNull(Builder $builder, array $filter): Builder
    {
        return $builder->whereNull(
            columns: $filter['column'],
            boolean: ($filter['boolean'] ?? 'and') !== 'or' ? 'and' : 'or',
            not: $filter['operator'] === 'is not null'
        );
    }

    private function applyFilterWith(Builder $builder, array $filter): Builder
    {
        return $builder->with($filter);
    }

    private function applyOrderBy(Builder $query, string $orderBy, bool $orderAsc): void
    {
        if (empty($orderBy)) {
            $query->orderBy($this->modelKeyName, 'DESC');

            return;
        }

        if (Str::contains($orderBy, '.')) {
            $orderByColumn = Str::afterLast($orderBy, '.');
            $table = $this->addDynamicJoin($query, Str::beforeLast($orderBy, '.'));
            $orderBy = $table . '.' . $orderByColumn;

            $query->orderBy($orderBy, $orderAsc ? 'ASC' : 'DESC');
        } else {
            $query->orderBy($orderBy, $orderAsc ? 'ASC' : 'DESC');
        }
    }

    /**
     * Rows with equal sort values have no defined order, so pages and chunked exports
     * could repeat one row and skip another. The key as the last order settles it.
     */
    private function applyOrderTiebreaker(Builder $query): void
    {
        $base = $query->getQuery();

        // A grouped or distinct query may only order by what it groups or selects.
        if (! $base->orders || $base->groups || $base->distinct || $base->unions) {
            return;
        }

        $key = $this->modelTable . '.' . $this->modelKeyName;

        foreach ($base->orders as $order) {
            if (in_array($order['column'] ?? null, [$key, $this->modelKeyName], true)) {
                return;
            }
        }

        // The direction of the last order, so an index on (sort column, key) serves both.
        // A raw order has none and falls back to ascending.
        $query->orderBy($key, data_get(end($base->orders), 'direction', 'asc'));
    }

    /**
     * Apply session filters to the query if present.
     */
    private function applySessionFilter(Builder $query): void
    {
        $sessionFilter = $this->sessionFilterInstance
            ?? SessionFilter::retrieve($this->getCacheKey());

        if ($sessionFilter instanceof SessionFilter) {
            $sessionFilter->getClosure()($query, $this);

            $this->sessionFilter = [
                'name' => $sessionFilter->name,
            ];
            $this->sessionFilterInstance = $sessionFilter;

            if (! $sessionFilter->loaded) {
                $this->userFilters = [];
                $sessionFilter->loaded = true;

                $sessionFilter->store();
            }
        } else {
            // the stored filter is gone (expired or flushed), so its name goes with it
            $this->sessionFilter = [];
        }
    }

    /**
     * Apply sorting to the query based on user or default ordering.
     */
    private function applySorting(Builder $query): void
    {
        if ($this->userOrderBy) {
            $orderBy = $this->userOrderBy;
            $orderAsc = $this->userOrderAsc;
        } else {
            $orderBy = $this->orderBy;
            $orderAsc = $this->orderAsc;
        }

        $multiSort = array_filter(
            $this->userMultiSort,
            fn (array $sort): bool => $this->isValidSortColumn($sort['column'])
        );

        // The newest first default would stay in front of a column that was added as the
        // first sort, which then changes nothing.
        if ($orderBy || (! $this->isSortable() && ! $multiSort)) {
            $this->applyOrderBy($query, $orderBy, $orderAsc);
        }

        foreach ($multiSort as $sort) {
            $this->applyOrderBy($query, $sort['column'], $sort['asc']);
        }
    }

    /**
     * Apply fixed and user filters to the query.
     */
    /**
     * A saved filter that asks for many values of the same relation column arrives as one
     * OR group per value, and every group turns into its own EXISTS subquery over the whole
     * table. Since they all test the same column the same way, one subquery accepting any
     * of the values gives the same rows for a fraction of the work.
     *
     * Only positive tests may be folded. "not A" OR "not B" is not "not in (A, B)", and the
     * relation wildcards have no value to collect, so those groups are left alone.
     *
     * @param  array<int, mixed>  $filters
     * @return array<int, mixed>
     */
    private function collapseOrGroupsOnSameRelationColumn(array $filters): array
    {
        $collapsed = [];
        $seen = [];

        foreach (array_values($filters) as $group) {
            $condition = is_array($group) && count($group) === 1 ? reset($group) : null;

            if (
                ! is_array($condition)
                || ! is_string($condition['column'] ?? null)
                || ! str_contains($condition['column'], '.')
                || ! in_array($condition['operator'] ?? null, $this->foldableFilterOperators(), true)
                || ! is_scalar($condition['value'] ?? null)
                || in_array($condition['value'], ['%*%', '%!*%'], true)
            ) {
                $collapsed[] = $group;

                continue;
            }

            $key = $condition['column'] . "\0" . $condition['operator'];

            if (! isset($seen[$key])) {
                $seen[$key] = count($collapsed);
                $condition['value'] = [$condition['value']];
                $collapsed[] = [$condition];

                continue;
            }

            $existing = reset($collapsed[$seen[$key]]);
            $existing['value'][] = $condition['value'];
            $collapsed[$seen[$key]] = [$existing];
        }

        return $collapsed;
    }

    /**
     * Operators whose OR conditions on one relation column may share a single subquery.
     * Every one of them is a positive test, so "A or B" is the same as testing for both
     * inside one subquery. A negated operator must not be folded: "not A" or "not B" is
     * not "neither A nor B".
     *
     * @return array<int, string>
     */
    private function foldableFilterOperators(): array
    {
        return ['=', 'like', 'contains', 'starts with', 'ends with'];
    }

    /**
     * The values a folded condition carries, or null for an ordinary single valued one.
     *
     * @param  array<string, mixed>  $filter
     * @return array<int, mixed>|null
     */
    private function foldedFilterValues(array $filter): ?array
    {
        return in_array($filter['operator'] ?? null, $this->foldableFilterOperators(), true)
            && is_array($filter['value'] ?? null)
                ? array_values($filter['value'])
                : null;
    }

    /**
     * Get the method name for a filter type.
     */
    private function getFilterMethodName(string $type): string
    {
        return 'applyFilter' . ucfirst($type);
    }

    private function isCountColumn(string $column): bool
    {
        if (! str_ends_with($column, '_count')) {
            return false;
        }

        $relationName = Str::camel(Str::beforeLast($column, '_count'));

        return in_array($relationName, $this->withCountRelations ?? []);
    }

    private function isDateColumn(string $column): bool
    {
        $formatters = $this->getFormatters();
        $cast = $formatters[$column] ?? null;

        if (is_string($cast) && in_array($cast, ['date', 'datetime', 'immutable_date', 'immutable_datetime'])) {
            return true;
        }

        // Check raw column name in model casts
        $parts = explode('.', $column);
        $col = end($parts);

        return str_contains($col, 'date') || str_ends_with($col, '_at');
    }

    private function isStringColumn(Builder $query, string $column): bool
    {
        return SchemaInfo::forModel($query->getModel())
            ->attribute(Str::afterLast($column, '.'))?->phpType === 'string';
    }

    /**
     * Migrate old userFilters format (with 'text' key) to unified format.
     */
    private function migrateFilterFormat(array $filters): array
    {
        if (! isset($filters['text'])) {
            return $filters;
        }

        // Old format — convert text filters to group 0
        $textGroup = [];
        foreach ($filters['text'] as $col => $value) {
            if ($value === '' || $value === null) {
                continue;
            }

            $parsed = $this->parseTextFilterValue($value, $col);
            $parsed['source'] = 'text';
            $textGroup[] = $parsed;

            // Also populate textFilters for input restoration
            $this->textFilters[$col] = $value;
        }

        unset($filters['text']);

        $sidebarGroups = array_values(
            array_filter($filters, fn ($v, $k) => is_numeric($k) && is_array($v), ARRAY_FILTER_USE_BOTH)
        );

        $result = $textGroup ? array_merge([$textGroup], $sidebarGroups) : $sidebarGroups;

        // Persist migrated format
        $this->userFilters = $result;

        return $result;
    }

    private function normalizeFilterValue(string $value, string $column): string|float
    {
        if ($this->isDateColumn($column)) {
            $date = $this->parseDateValue(trim($value));
            if ($date) {
                return $date;
            }
        }

        return $this->normalizeNumericValue($value);
    }

    private function normalizeNumericValue(string $value): string|float
    {
        $trimmed = trim($value);

        // Already valid numeric (English format or integer)
        if (is_numeric($trimmed)) {
            return (float) $trimmed;
        }

        // Detect which separator is the decimal: the LAST comma or dot
        $lastComma = strrpos($trimmed, ',');
        $lastDot = strrpos($trimmed, '.');

        if ($lastComma !== false && $lastDot !== false) {
            // Both present — last one is the decimal separator
            if ($lastComma > $lastDot) {
                // 1.234,56 → comma is decimal
                $normalized = str_replace('.', '', $trimmed);
                $normalized = str_replace(',', '.', $normalized);
            } else {
                // 1,234.56 → dot is decimal
                $normalized = str_replace(',', '', $trimmed);
            }

            return is_numeric($normalized) ? (float) $normalized : $trimmed;
        }

        if ($lastComma !== false) {
            // Only comma: treat as decimal if 1-2 digits follow (39,99 → 39.99)
            $afterComma = substr($trimmed, $lastComma + 1);
            if (strlen($afterComma) <= 2) {
                $normalized = str_replace(',', '.', $trimmed);

                return is_numeric($normalized) ? (float) $normalized : $trimmed;
            }
        }

        return $trimmed;
    }

    /**
     * Text columns compare lexicographically, so '80331' <= '9999' would be true.
     * Cast them so a numeric filter value is compared as a number.
     */
    private function numericColumnExpression(Builder $query, string $column): string
    {
        return 'cast(' . $query->getGrammar()->wrap($query->qualifyColumn($column)) . ' as decimal(20,6))';
    }

    private function parseDateValue(string $value): ?string
    {
        // Full date: dd.mm.yyyy or dd/mm/yyyy
        if (preg_match('#^(\d{1,2})[./](\d{1,2})[./](\d{4})$#', $value, $m)) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }

        // Partial: dd.mm or mm.yyyy
        if (preg_match('#^(\d{1,2})[./](\d{1,2})$#', $value, $m)) {
            // If second part > 12, treat as dd.mm with implicit current year
            if ((int) $m[2] > 12) {
                return null;
            }

            return sprintf('%04d-%02d-%02d', (int) date('Y'), (int) $m[2], (int) $m[1]);
        }

        // Already in Y-m-d format
        if (preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})$#', $value)) {
            return $value;
        }

        // Partial Y-m
        if (preg_match('#^(\d{4})-(\d{1,2})$#', $value)) {
            return $value;
        }

        return null;
    }

    private function parseTextFilterValue(string $value, string $column): array
    {
        $trimmed = trim($value);

        // Support "is null" / "is not null" (case insensitive, optionally quoted)
        if (preg_match('/^["\']?(is\s+null|is\s+not\s+null)["\']?$/i', $trimmed, $matches)) {
            return [
                'column' => $column,
                'operator' => strtolower(preg_replace('/\s+/', ' ', $matches[1])),
                'value' => null,
            ];
        }

        // Support !* (whereDoesntHave) and * (whereHas) for relation columns
        if ($trimmed === '!*') {
            return [
                'column' => $column,
                'operator' => 'like',
                'value' => '%!*%',
            ];
        }

        if ($trimmed === '*') {
            return [
                'column' => $column,
                'operator' => 'like',
                'value' => '%*%',
            ];
        }

        // = or != without value → is null / is not null
        if (preg_match('/^(!=|=)\s*$/', $trimmed, $matches)) {
            return [
                'column' => $column,
                'operator' => $matches[1] === '=' ? 'is null' : 'is not null',
                'value' => null,
            ];
        }

        // Support operator prefixes: >=, <=, !=, >, <, =
        if (preg_match('/^(>=|<=|!=|>|<|=)\s*(.+)$/', $trimmed, $matches)) {
            $filterValue = $this->normalizeFilterValue($matches[2], $column);

            return [
                'column' => $column,
                'operator' => $matches[1],
                'value' => $filterValue,
            ];
        }

        // Columns with value lists (enums, states, booleans) use exact match
        // Support ! prefix for negation (e.g. "!open" → operator != value "open")
        if (isset($this->filterValueLists[$column])) {
            $operator = '=';
            if (str_starts_with($trimmed, '!')) {
                $operator = '!=';
                $value = substr($trimmed, 1);
            }

            return [
                'column' => $column,
                'operator' => $operator,
                'value' => $value,
            ];
        }

        // Date columns: parse localized date format to Y-m-d
        if ($this->isDateColumn($column)) {
            $date = $this->parseDateValue($trimmed);
            if ($date) {
                return [
                    'column' => $column,
                    'operator' => 'like',
                    'value' => $date . '%',
                ];
            }
        }

        return [
            'column' => $column,
            'operator' => 'like',
            'value' => '%' . $value . '%',
        ];
    }

    /**
     * Resolve the casts array for a dot-notation column by traversing relations.
     *
     * @return array<string, string>
     */
    private function resolveCastsForColumn(Model $item, string $col): array
    {
        $parts = explode('.', $col);
        array_pop($parts);

        try {
            $related = SchemaInfo::relatedModelForPath($item, implode('.', $parts));

            return $related ? app($related)->getCasts() : [];
        } catch (Throwable) {
            return [];
        }
    }
}
