<?php

namespace TeamNiftyGmbH\DataTable\Traits\DataTables;

use BadMethodCallException;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use ReflectionException;
use ReflectionMethod;
use Spatie\ModelStates\State;
use TeamNiftyGmbH\DataTable\Formatters\FormatterRegistry;
use TeamNiftyGmbH\DataTable\Helpers\SchemaInfo;
use TeamNiftyGmbH\DataTable\ModelInfo\Attribute;
use Throwable;

trait SupportsRelations
{
    public array $displayPath = [];

    public ?string $loadedPath = null;

    public array $selectedCols = [];

    public array $selectedRelations = [];

    #[Locked]
    public array $with = [];

    protected array $withCountRelations = [];

    #[Renderless]
    public function getFilterableColumns(?string $name = null): array
    {
        return $this->constructWith()[2];
    }

    /**
     * The filter offers the relations of the root model, whatever relation the
     * column tree currently shows.
     */
    #[Renderless]
    public function getFilterRelations(): array
    {
        return $this->getAvailableModelRelations($this->getModel());
    }

    public function getRelationTableCols(?string $relationName = null): array
    {
        $modelInfo = SchemaInfo::forModel($this->getModel());

        if ($relationName && $this->isHiddenOn($this->getModel(), $relationName)) {
            return [];
        }

        if ($relationName && $modelInfo->relation($relationName)?->related) {
            $modelInfo = SchemaInfo::forModel($modelInfo->relation($relationName)->related);
        }

        return $modelInfo
            ->attributes
            ->filter(fn ($attribute) => ! $attribute->virtual && ! $this->isHiddenOn($modelInfo->class, $attribute->name))
            ->when(
                $this->availableCols !== ['*'],
                fn ($attributes) => $attributes->whereIn('name', $this->availableCols)
            )
            ->each(fn (Attribute $attribute) => $this->getFilterValueList(ltrim($relationName . '.' . $attribute->name, '.'), $attribute))
            ->pluck('formatter', 'name')
            ->toArray();
    }

    #[Renderless]
    public function getSidebarData(): array
    {
        if (empty($this->selectedCols)) {
            $this->loadRelation($this->getModel());
        }

        $this->getRelationTableCols();

        return [
            'selectedCols' => $this->selectedCols,
            'selectedRelations' => $this->selectedRelations,
            'filterValueLists' => $this->filterValueLists,
        ];
    }

    #[Renderless]
    public function loadRelation(?string $model = null, ?string $relationName = null): array
    {
        if ($this->availableRelations !== ['*'] &&
            ! in_array($relationName, $this->availableRelations) &&
            ! is_null($relationName)
        ) {
            return ['cols' => [], 'relations' => [], 'displayPath' => []];
        }

        $loadedPath = $relationName ? ($this->loadedPath ? $this->loadedPath . '.' : '') . $relationName : null;

        // the model comes from the client, so it is only accepted when the path leads to it
        $pathModel = $this->relatedModelForTreePath($loadedPath);
        if (! $pathModel || ($model && ! is_a($pathModel, $model, true))) {
            return ['cols' => [], 'relations' => [], 'displayPath' => []];
        }

        $model = $pathModel;
        $this->loadedPath = $loadedPath;

        $path = [];
        $previousPath = null;
        if ($this->loadedPath) {
            foreach (explode('.', $this->loadedPath) as $loadedSegment) {
                $path[] = [
                    'value' => $previousPath ? $previousPath . '.' . $loadedSegment : $loadedSegment,
                    'label' => __(Str::headline($loadedSegment)),
                ];

                $previousPath = $previousPath ? $previousPath . '.' . $loadedSegment : $loadedSegment;
            }
        }

        $this->displayPath = $path;

        $schemaInfo = SchemaInfo::forModel($model);
        $this->selectedRelations = $this->getAvailableModelRelations($model);

        $selectedCols = $schemaInfo->attributes
            ->reject(fn (Attribute $attribute): bool => $this->isHiddenOn($model, $attribute->name))
            ->pluck('name')
            ->toArray();

        if ($this->availableCols !== ['*']) {
            $selectedCols = array_intersect($selectedCols, $this->availableCols);
        }

        $this->selectedCols = array_map(function ($item) use ($schemaInfo) {
            $slug = $this->loadedPath ? $this->loadedPath . '.' . $item : $item;
            $attributeInfo = $schemaInfo->attribute($item);

            return [
                'label' => __(Str::headline($item)),
                'col' => $item,
                'slug' => $slug,
                'virtual' => $attributeInfo->virtual,
                'type' => $attributeInfo->type,
                'attribute' => implode('.', array_map(fn ($segment) => Str::snake($segment), explode('.', $slug))),
            ];
        }, $selectedCols);

        Cache::put(
            $this->relationTreeCacheKey($this->loadedPath),
            [
                'cols' => $this->selectedCols,
                'relations' => $this->selectedRelations,
                'displayPath' => $path,
            ]
        );

        return [
            'cols' => $this->selectedCols,
            'relations' => $this->selectedRelations,
            'displayPath' => $path,
        ];
    }

    #[Renderless]
    public function loadSlug(?string $path = null): array
    {
        if ($this->availableRelations !== ['*'] && ! in_array($path, $this->availableRelations)) {
            return ['cols' => [], 'relations' => []];
        }

        if (! $this->relatedModelForTreePath($path)) {
            return ['cols' => [], 'relations' => []];
        }

        $this->loadedPath = $path;
        $data = Cache::get($this->relationTreeCacheKey($path));

        if (is_null($data)) {
            if ($path) {
                $this->loadedPath = null;

                foreach (explode('.', $path) as $segment) {
                    $this->loadRelation(relationName: $segment);
                }
            } else {
                $this->loadRelation($this->getModel());
            }

            $data = Cache::get($this->relationTreeCacheKey($path));
        }

        return [
            'cols' => data_get($data, 'cols', []),
            'relations' => data_get($data, 'relations', []),
            'displayPath' => data_get($data, 'displayPath', []),
        ];
    }

    public function mountSupportsRelations(): void
    {
        $this->loadRelation($this->getModel());
    }

    protected function addDynamicJoin(Builder $query, string $relationPath, array $additionalSelects = []): string
    {
        $relationParts = explode('.', $relationPath);
        $model = $query->getModel();

        // Start with the columns from the main model
        $selects = [$model->getTable() . '.*'];

        // every table the query already reaches, so a hop that lands on one of them
        // gets an alias instead of joining the same name twice. Joins from earlier
        // calls count too, a multi sort walks this method once per column
        $usedTables = [$model->getTable()];
        foreach ($query->getQuery()->joins ?? [] as $join) {
            if (is_string($join->table)) {
                $usedTables[] = Str::contains($join->table, ' as ')
                    ? Str::afterLast($join->table, ' as ')
                    : $join->table;
            }
        }

        $relatedTable = null;
        $parentTable = $model->getTable();
        foreach ($relationParts as $relationName) {
            $relationName = Str::camel($relationName);

            if (! SchemaInfo::forModel($model)->relation($relationName)) {
                throw new Exception("Relation '{$relationName}' is not defined on " . $model::class);
            }

            $relation = $model->$relationName();

            if (! $relation instanceof \Illuminate\Database\Eloquent\Relations\Relation) {
                throw new Exception("Method '{$relationName}' on " . $model::class . ' does not return a relation.');
            }

            $relatedModel = $relation->getRelated();
            $relatedTable = $this->uniqueJoinAlias($relatedModel->getTable(), $usedTables);
            $joinTarget = $relatedTable === $relatedModel->getTable()
                ? $relatedTable
                : $relatedModel->getTable() . ' as ' . $relatedTable;

            if (method_exists($relation, 'getForeignKeyName') && method_exists($relation, 'getOwnerKeyName')) {
                // For belongsTo relationships
                $foreignKey = $relation->getForeignKeyName();
                $ownerKey = $relation->getOwnerKeyName();
                // a left join, so rows without the relation stay in the result
                $query->leftJoin($joinTarget, "$parentTable.$foreignKey", '=', "$relatedTable.$ownerKey");
            } elseif (method_exists($relation, 'getForeignKey') && method_exists($relation, 'getLocalKeyName')) {
                // For hasOne and hasMany relationships
                $foreignKey = $relation->getForeignKey();
                $localKey = $relation->getLocalKeyName();
                $query->leftJoin($joinTarget, "$relatedTable.$foreignKey", '=', "$parentTable.$localKey");
            } else {
                return $model->getTable();
            }

            $selects[] = "$relatedTable.*";
            $usedTables[] = $relatedTable;

            // Update the model to the next relation's model
            $model = $relatedModel;
            $parentTable = $relatedTable;
        }

        // Add any additional selects specified by the user
        foreach ($additionalSelects as $additionalSelect) {
            $selects[] = $additionalSelect;
        }

        $query->select($selects);

        return $relatedTable;
    }

    protected function constructWith(): array
    {
        // cache key for the enabled cols
        $cacheKey = md5(json_encode($this->enabledCols) . $this->getCacheKey() . app()->getLocale());
        $withCacheKey = config('tall-datatables.cache_key') . SchemaInfo::WITH_CACHE_KEY_SUFFIX;
        $cached = Cache::get($withCacheKey);

        // Clear stale cache from pre-SchemaInfo era that may contain unserializable objects
        if ($cached && ! is_array(data_get($cached, $cacheKey . '.0'))) {
            Cache::forget($withCacheKey);
            $cached = null;
        }

        if ($cached && data_get($cached, $cacheKey, false)) {
            $result = $cached[$cacheKey];

            // Restore withCountRelations from enabledCols
            $this->withCountRelations = [];
            foreach ($this->enabledCols as $col) {
                if (str_ends_with($col, '_count')) {
                    $relationName = Str::camel(Str::beforeLast($col, '_count'));

                    if (SchemaInfo::forModel($this->getModel())->relation($relationName)) {
                        $this->withCountRelations[$col] = $relationName;
                    }
                }
            }

            return $result;
        }

        $modelBase = app($this->getModel());
        $with = ['__root__' => []];
        $relationTables = [];
        $modelInfos = [];
        $filterable = [];
        $sortable = [];
        $relatedFormatters = [];
        $maxToManyHops = config('tall-datatables.max_relation_column_to_many_hops', 1);
        $this->withCountRelations = [];

        foreach (array_merge($this->enabledCols, $this->getReturnKeys()) as $enabledCol) {
            // Handle _count columns: e.g. 'posts_count' → withCount('posts').
            // Without such a relation it is a plain column like 'row_count'.
            if (str_ends_with($enabledCol, '_count')
                && SchemaInfo::forModel($modelBase)->relation(Str::camel(Str::beforeLast($enabledCol, '_count')))
            ) {
                $this->withCountRelations[$enabledCol] = Str::camel(Str::beforeLast($enabledCol, '_count'));
                $filterable[] = $enabledCol;
                $sortable[] = $enabledCol;

                continue;
            }

            // a column that turns out to be unusable must not leave its eager loads
            // behind, every surviving hop is still loaded and hydrated for each row
            $withBeforeCol = $with;
            $relationTablesBeforeCol = $relationTables;

            $segments = explode('.', $enabledCol);
            $fieldName = array_pop($segments);

            $toManyHops = 0;
            $visitedModels = [$modelBase::class];

            $path = null;
            $model = null;
            $relationInstance = null;
            foreach ($segments as $segment) {
                $relationName = Str::camel($segment);
                $parentPath = $path;
                $path = $path ? $path . '.' . $relationName : $relationName;

                try {
                    // a column comes from the client, a segment that is no relation must never be called
                    if (! SchemaInfo::forModel($model ?? $modelBase)->relation($relationName)) {
                        throw new BadMethodCallException();
                    }

                    $relationInstance = ($model ?? $modelBase)->{$relationName}();
                } catch (BadMethodCallException) {
                    $this->enabledCols = array_values(array_diff($this->enabledCols, [$enabledCol]));
                    $with = $withBeforeCol;
                    $relationTables = $relationTablesBeforeCol;

                    continue 2;
                }

                try {
                    $model = $relationInstance->getRelated();
                } catch (Throwable) {
                    $model = null;
                }

                $isToManyHop = $relationInstance instanceof HasMany
                    || $relationInstance instanceof HasManyThrough
                    || $relationInstance instanceof BelongsToMany
                    || $relationInstance instanceof MorphMany;

                // The relation tree offers relations one level at a time and never notices
                // when a path returns to a model it already visited, so a self referencing
                // relation can be clicked into a circle (category.categorizables.categories)
                // that keeps multiplying the hydrated object graph until the worker dies.
                // A circle is never a column anybody wants, so it is dropped. Depth alone
                // is the user's choice and only capped where an instance asks for it.
                if ($isToManyHop) {
                    $toManyHops++;

                    if (($model && in_array($model::class, $visitedModels, true))
                        || ($maxToManyHops > 0 && $toManyHops > $maxToManyHops)
                    ) {
                        $this->enabledCols = array_values(array_diff($this->enabledCols, [$enabledCol]));
                        $with = $withBeforeCol;
                        $relationTables = $relationTablesBeforeCol;

                        continue 2;
                    }
                }

                if ($model) {
                    $visitedModels[] = $model::class;
                }

                // a MorphTo resolves to several related tables, so its columns must stay unqualified
                if ($model && ! $relationInstance instanceof MorphTo) {
                    $relationTables[$path] = $model->getTable();
                }

                if ($relationInstance instanceof BelongsTo) {
                    if (method_exists($relationInstance, 'getOwnerKeyName')) {
                        $with[$path][] = $relationInstance->getOwnerKeyName();
                    }

                    if (method_exists($relationInstance, 'getForeignKeyName')) {
                        $with[$parentPath ?? '__root__'][] = $relationInstance->getForeignKeyName();
                    }
                } elseif ($relationInstance instanceof MorphToMany) {
                    if (method_exists($relationInstance, 'getRelatedKeyName')) {
                        $with[$path][] = $relationInstance->getRelatedKeyName();
                    }
                } else {
                    if (method_exists($relationInstance, 'getOwnerKeyName')) {
                        $with[$parentPath ?? '__root__'][] = $relationInstance->getOwnerKeyName();
                    }

                    if (method_exists($relationInstance, 'getForeignKeyName')) {
                        $with[$path][] = $relationInstance->getForeignKeyName();
                    }
                }
            }

            // check if the field is virtual or has a value list to filter
            // if $model is empty, we are on the root model
            if ($modelInfos[$model ? $model::class : $this->getModel()] ?? false) {
                $modelInfo = $modelInfos[$model ? $model::class : $this->getModel()];
            } else {
                $modelInfo = SchemaInfo::forModel($model ? $model::class : $this->getModel());
                $modelInfos[$model ? $model::class : $this->getModel()] = $modelInfo;
            }

            $attributeInfo = $modelInfo->attribute($fieldName);

            $isManyRelation = $relationInstance instanceof HasMany
                || $relationInstance instanceof HasManyThrough
                || $relationInstance instanceof BelongsToMany
                || $relationInstance instanceof MorphMany;

            if (! data_get($attributeInfo, 'virtual', true)) {
                if (data_get($with, $path ?? '__root__', false) !== ['*']) {
                    $with[$path ?? '__root__'][] = $fieldName;
                }

                $filterable[] = $enabledCol;
                $this->getFilterValueList($enabledCol, $attributeInfo);

                // only sortable if the field is not virtual and the relation is a
                // belongsTo: joining any other kind either repeats the parent row or
                // has no single table to sort on
                if (
                    ! $segments
                    || (
                        $relationInstance instanceof BelongsTo
                        && ! $relationInstance instanceof MorphTo
                    )
                ) {
                    $sortable[] = $enabledCol;
                }

                if ($isManyRelation) {
                    $relatedFormatters[$enabledCol] = $attributeInfo->formatter
                        ? ['array', ['elementFormatter' => $attributeInfo->formatter]]
                        : 'array';
                } elseif ($attributeInfo->cast && app(FormatterRegistry::class)->isEnum($attributeInfo->cast)) {
                    $relatedFormatters[$enabledCol] = $attributeInfo->cast;
                } elseif ($attributeInfo->formatter) {
                    $relatedFormatters[$enabledCol] = $attributeInfo->formatter;
                }
            } else {
                // a virtual attribute is enabled, as we dont know which other fields are required
                // for the virtual attribute we cant use the select statement
                $with[$path ?? '__root__'] = ['*'];
            }
        }

        $select = Arr::pull($with, '__root__');
        $select = array_map(fn ($field) => $modelBase->getTable() . '.' . $field, $select);
        foreach ($with as $name => $item) {
            $columns = array_values(array_unique($item));
            $table = $relationTables[$name] ?? null;

            // relations that join (through, pivot) select from more than one table,
            // so an unqualified column like "id" would be ambiguous
            if ($table && $columns !== ['*']) {
                $columns = array_map(fn ($field) => $table . '.' . $field, $columns);
            }

            $with[$name] = $name . ':' . implode(',', $columns);
        }

        $returnValue = [
            array_values($with),
            $select,
            $filterable,
            json_decode(json_encode($this->filterValueLists ?? []), true),
            array_values(array_unique($sortable ?? [])),
            json_decode(json_encode($relatedFormatters), true),
            $this->enabledCols,
        ];

        Cache::put(
            $withCacheKey,
            array_merge($cached ?? [], [$cacheKey => $returnValue])
        );

        return $returnValue;
    }

    protected function getAvailableModelRelations(string $model): array
    {
        $relations = $this->getModelRelations(SchemaInfo::forModel($model));

        return $this->availableRelations === ['*']
            ? $relations
            : array_intersect_key($relations, array_flip($this->availableRelations));
    }

    protected function getFilterValueList(string $enabledCol, Attribute $attributeInfo): void
    {
        if ($this->filterValueLists[$enabledCol] ?? false) {
            return;
        }

        if ($attributeInfo->phpType === 'bool' || $attributeInfo->cast === 'boolean') {
            $this->filterValueLists[$enabledCol] = [
                [
                    'value' => 1,
                    'label' => __('Yes'),
                ],
                [
                    'value' => 0,
                    'label' => __('No'),
                ],
            ];

            return;
        }

        if (is_a($attributeInfo->cast, State::class, true)) {
            $this->filterValueLists[$enabledCol] = $attributeInfo->cast::getStateMapping()
                ->mapWithKeys(function ($state, $key) {
                    return [$key => [
                        'value' => $key,
                        'label' => __($key),
                    ]];
                })
                ->values()
                ->toArray();

            return;
        }

        if (! $attributeInfo->cast || ! class_exists($attributeInfo->cast)) {
            return;
        }

        if (app(FormatterRegistry::class)->isEnum($attributeInfo->cast)) {
            $this->filterValueLists[$enabledCol] = array_map(fn ($enum) => [
                'value' => $enum->value,
                // the same rule the cells follow, see EnumFormatter
                'label' => method_exists($enum, 'label')
                    ? $enum->label()
                    : __(Str::headline($enum->name)),
            ], $attributeInfo->cast::cases());
        }
    }

    protected function getModelRelations(SchemaInfo $schemaInfo): array
    {
        $modelQuery = app($schemaInfo->class);
        $modelRelations = [];
        foreach ($schemaInfo->relations as $relation) {
            if ($this->isHiddenOn($schemaInfo->class, $relation->name)) {
                continue;
            }

            try {
                if (! $modelQuery->relationResolver($schemaInfo->class, $relation->name)) {
                    $reflection = new ReflectionMethod($modelQuery, $relation->name);

                    if ($reflection->getModifiers() !== ReflectionMethod::IS_PUBLIC) {
                        continue;
                    }
                }

                $relationInstance = $modelQuery->{$relation->name}();

                // exclude morph relations
                if ($relationInstance instanceof MorphTo) {
                    continue;
                }

                $currentPath = $relation->name;

                data_set($modelRelations, $currentPath . '.model', $relation->related);
                data_set($modelRelations, $currentPath . '.label', __(Str::headline($relation->name)));
                data_set($modelRelations, $currentPath . '.name', $relation->name);
                data_set($modelRelations, $currentPath . '.type', $relation->type);

                if (method_exists($relationInstance, 'getOwnerKeyName')) {
                    data_set($modelRelations, $currentPath . '.keys.owner', $relationInstance->getOwnerKeyName());
                }

                if (method_exists($relationInstance, 'getForeignKeyName')) {
                    data_set($modelRelations, $currentPath . '.keys.foreign', $relationInstance->getForeignKeyName());
                }

                if (method_exists($relationInstance, 'getRelatedPivotKeyName')) {
                    data_set($modelRelations, $currentPath . '.keys.owner', $relationInstance->getRelatedPivotKeyName());
                }

                if (method_exists($relationInstance, 'getForeignPivotKeyName')) {
                    data_set($modelRelations, $currentPath . '.keys.foreign', $relationInstance->getForeignPivotKeyName());
                }

                if (method_exists($relationInstance, 'getMorphType')) {
                    data_set($modelRelations, $currentPath . '.keys.foreign', $relationInstance->getMorphType());
                }
            } catch (ReflectionException|BadMethodCallException) {
            }
        }

        return $modelRelations;
    }

    protected function relatedModelForTreePath(?string $path): ?string
    {
        $model = $this->getModel();

        foreach ($path ? explode('.', $path) : [] as $segment) {
            $model = data_get($this->getAvailableModelRelations($model), [$segment, 'model']);

            if (! is_string($model)) {
                return null;
            }
        }

        return $model;
    }

    protected function relationTreeCacheKey(?string $path): string
    {
        // the tree depends on the table too, available cols and relations differ per table
        return 'relation-tree-widget.' . App::getLocale() . '.' . $this->getCacheKey() . '.'
            . $this->getModel() . '.' . $path;
    }

    /**
     * A relation hop that lands on a table the query already joined needs its own
     * alias, otherwise the same name appears twice and the database rejects the
     * statement. A self referencing relation such as a category pointing at its
     * parent is the common case.
     *
     * @param  array<int, string>  $usedTables
     */
    protected function uniqueJoinAlias(string $table, array $usedTables): string
    {
        if (! in_array($table, $usedTables, true)) {
            return $table;
        }

        $suffix = 2;
        while (in_array($table . '_' . $suffix, $usedTables, true)) {
            $suffix++;
        }

        $alias = $table . '_' . $suffix;

        // identifiers are capped at 64 characters, a long relation path would be cut
        // off and could collide with another hop
        return strlen($alias) > 64
            ? 'tdt_' . substr(md5($alias), 0, 16) . '_' . $suffix
            : $alias;
    }
}
