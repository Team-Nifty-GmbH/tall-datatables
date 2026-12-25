<?php

namespace TeamNiftyGmbH\DataTable;

use BadMethodCallException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\View\ComponentAttributeBag;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Livewire\Features\SupportIslands\Compiler\IslandCompiler;
use TallStackUi\Traits\Interactions;
use TeamNiftyGmbH\DataTable\Helpers\SchemaInfo;
use TeamNiftyGmbH\DataTable\Helpers\SessionFilter;
use TeamNiftyGmbH\DataTable\ModelInfo\Attribute;
use TeamNiftyGmbH\DataTable\Traits\DataTables\BuildsQueries;
use TeamNiftyGmbH\DataTable\Traits\DataTables\GuardsLockedProperties;
use TeamNiftyGmbH\DataTable\Traits\DataTables\StoresSettings;
use TeamNiftyGmbH\DataTable\Traits\DataTables\SupportsAggregation;
use TeamNiftyGmbH\DataTable\Traits\DataTables\SupportsExporting;
use TeamNiftyGmbH\DataTable\Traits\DataTables\SupportsGrouping;
use TeamNiftyGmbH\DataTable\Traits\DataTables\SupportsRelations;
use TeamNiftyGmbH\DataTable\Traits\DataTables\SupportsSelecting;
use TeamNiftyGmbH\DataTable\Traits\DataTables\SupportsSorting;
use Throwable;
use function Livewire\store;

class DataTable extends Component
{
    use BuildsQueries, GuardsLockedProperties, Interactions, StoresSettings, SupportsAggregation, SupportsExporting, SupportsGrouping,
        SupportsRelations, SupportsSelecting, SupportsSorting;

    /**
     * Whether a column label may wrap over several lines.
     *
     * Off by default. With the automatic layout the widest thing in a column
     * decides its width, and a label on a single line is unbreakable, so a
     * column is never narrower than its own heading however short its values
     * are. Turning this on lets the values decide the width again and fits more
     * of a table on screen, at the cost of a taller heading row.
     *
     * Static on purpose: it describes the table rather than its state, so it
     * stays out of the payload and cannot be set from the browser.
     */
    public static bool $wrapColumnLabels = false;

    public string $activeLayout = '';

    public array $appends = [];

    #[Locked]
    public array $availableCols = ['*'];

    #[Locked]
    public array $availableRelations = ['*'];

    public array $colLabels = [];

    public array $columnLabels = [];

    public array $colWidths = [];

    public array $data = [];

    public array $enabledCols = [];

    #[Locked]
    public array $filters = [];

    public array $filterValueLists = [];

    public array $formatters = [];

    #[Locked]
    public bool $hasHead = true;

    public bool $hasInfiniteScroll = false;

    public bool $hasNoRedirect = false;

    #[Locked]
    public bool $hasRelevance = false;

    #[Locked]
    public bool $hasSidebar = true;

    public bool $hasStickyCols = true;

    public string $headline = '';

    public bool $initialized = false;

    #[Locked]
    public bool $isFilterable = true;

    public ?bool $isSearchable = null;

    public array $kanbanLaneMeta = [];

    public ?int $loadedFilterId = null;

    public bool $loadingFilter = false;

    #[Locked]
    public ?string $modelKeyName = null;

    #[Locked]
    public ?string $modelTable = null;

    public bool $orderAsc = true;

    public string $orderBy = '';

    public int $page = 1;

    public int $perPage = 15;

    #[Locked]
    public bool $positiveEmptyState = false;

    public bool $rendersSidebar = false;

    public string $search = '';

    public array $sessionFilter = [];

    public bool $showFilterInputs = true;

    public array $sortable = ['*'];

    public array $stickyCols = [];

    public array $textFilters = [];

    /** Shown columns that only exist in the result, so the filter row offers no input for them. */
    #[Locked]
    public array $unfilterableCols = [];

    public array $userFilters = [];

    public array $userMultiSort = [];

    public bool $userOrderAsc = true;

    public string $userOrderBy = '';

    /**
     * Number of rows select all covers. Kept apart from $data,
     * which is emptied in dehydrate() and never reaches the client.
     */
    #[Locked]
    public int $wildcardSelectTotal = 0;

    public bool $withSoftDeletes = false;

    protected ?string $includeAfter = null;

    protected ?string $includeBefore = null;

    protected $listeners = ['dataTableReload' => 'reloadData'];

    protected string $model;

    protected ?SessionFilter $sessionFilterInstance = null;

    protected bool $useWireNavigate = true;

    protected string $view = 'tall-datatables::livewire.data-table';

    private ?array $cachedActions = null;

    /** @internal Cached per-request to avoid repeated expensive computation */
    private ?array $cachedViewData = null;

    private bool $dataLoadedThisRequest = false;

    public function __serialize(): array
    {
        if (! $this->sessionFilterInstance) {
            $this->sessionFilterInstance = SessionFilter::retrieve($this->getCacheKey());
        }

        return (array) $this;
    }

    public function mount(): void
    {
        if (! $this->modelKeyName || ! $this->modelTable) {
            $model = app($this->getModel());
            $this->modelKeyName = $this->modelKeyName ?: $model->getKeyName();
            $this->modelTable = $this->modelTable ?: $model->getTable();
        }

        $this->colLabels = $this->getColLabels();
    }

    public function render(): View|Factory|Application|null
    {
        if (! $this->initialized) {
            $this->loadData(forceRender: true);
        }

        return view($this->getView(), $this->getViewData());
    }

    /**
     * Clear data and per-request caches before sending to client.
     * Data is only needed during render, not in the snapshot.
     */
    public function dehydrate(): void
    {
        $this->data = [];
        $this->cachedViewData = null;
        $this->cachedActions = null;
        $this->dataLoadedThisRequest = false;
    }

    protected function getTableActions(): array
    {
        return [];
    }

    #[Renderless]
    public function applyUserFilters(): void
    {
        // Sync textFilters with userFilters (sidebar may have added/removed text-source filters)
        $activeTextCols = [];
        foreach ($this->userFilters as $groupIndex => $group) {
            if (! is_array($group)) {
                continue;
            }

            foreach ($group as $filter) {
                if (($filter['source'] ?? '') === 'text') {
                    $activeTextCols[$groupIndex][$filter['column']] = true;
                }
            }
        }

        // Remove textFilters entries that are no longer in userFilters
        foreach ($this->textFilters as $groupIndex => $filtersInGroup) {
            if (! is_array($filtersInGroup)) {
                continue;
            }

            foreach (array_keys($filtersInGroup) as $col) {
                if (! isset($activeTextCols[$groupIndex][$col])) {
                    unset($this->textFilters[$groupIndex][$col]);
                }
            }

            if (empty($this->textFilters[$groupIndex])) {
                unset($this->textFilters[$groupIndex]);
            }
        }

        $this->colLabels = $this->getColLabels();
        $this->loadedFilterId = null;
        $this->startSearch();
    }

    #[Renderless]
    public function clearFiltersAndSort(): void
    {
        $this->userFilters = [];
        $this->textFilters = [];
        $this->userOrderBy = '';
        $this->userOrderAsc = true;
        $this->userMultiSort = [];
        $this->search = '';
        $this->groupBy = null;
        $this->loadedFilterId = null;
        $this->forgetSessionFilter();
        $this->startSearch();

        $this->js(<<<'JS'
            $el.querySelectorAll("thead input[type=search]").forEach(i => i.value = "");
            $el.querySelectorAll("thead select").forEach(s => s.value = "");
        JS);
    }

    /**
     * @deprecated No longer needed - v2 never skips render
     */
    public function forceRender(): void
    {
        // v2: kept for backwards compatibility but no-ops
    }

    public function forgetSessionFilter(bool $loadData = false): void
    {
        SessionFilter::forget($this->getCacheKey());
        $this->sessionFilter = [];
        $this->sessionFilterInstance = null;

        if ($loadData) {
            $this->loadData();
        }
    }

    public function formatFilterBadgeValue(string $column, string $value): string
    {
        $registry = app(Formatters\FormatterRegistry::class);
        $formatterKey = $this->getFormatters()[$column] ?? null;

        if (! $formatterKey) {
            $casts = app($this->getModel())->getCasts();
            $castValue = $casts[$column] ?? null;
            $formatterKey = is_array($castValue) ? ($castValue[0] ?? null) : $castValue;
        }

        if (! $formatterKey) {
            return $value;
        }

        try {
            $formatter = $registry->resolve($formatterKey);
            $numericValue = is_numeric($value) ? (float) $value : $value;
            $formatted = $formatter->format($numericValue, [
                '_dbTimezone' => $this->getDatabaseTimezone(),
                '_displayTimezone' => $this->getDisplayTimezone(),
            ]);

            return strip_tags(is_array($formatted) ? ($formatted['display'] ?? $formatted['raw'] ?? $value) : $formatted);
        } catch (Throwable) {
            return $value;
        }
    }

    #[Renderless]
    public function getAvailableCols(): array
    {
        $availableCols = $this->availableCols === ['*']
            ? SchemaInfo::forModel($this->getModel())->attributes->pluck('name')->toArray()
            : $this->availableCols;

        return array_values(array_filter(
            array_unique(array_merge(
                $this->enabledCols,
                $availableCols,
                [$this->modelKeyName ?? app($this->getModel())->getKeyName()]
            )),
            fn (string $column): bool => ! $this->isHiddenColumn($column)
        ));
    }

    #[Renderless]
    public function getAvailableLayouts(): array
    {
        return $this->availableLayouts();
    }

    #[Renderless]
    public function getColLabels(?array $cols = null): array
    {
        $colLabels = array_flip(
            $cols ?: array_merge(
                $this->enabledCols,
                $this->getAggregatable(),
                $this->getGroupableCols(),
                array_filter(
                    Arr::dot($this->userFilters),
                    fn ($key) => str_ends_with($key, '.column'),
                    ARRAY_FILTER_USE_KEY
                )
            )
        );

        array_walk($colLabels, function (&$value, $key): void {
            if (str_contains($key, '.') && ! ($this->columnLabels[$key] ?? false)) {
                $relation = explode('.', Str::beforeLast($key, '.'));
                $column = Str::afterLast($key, '.');
                $relation = array_map(fn ($part) => __(Str::headline($part)), $relation);
                $value = implode(' -> ', $relation) . ' -> ' . __(Str::headline($column));
            } elseif (str_ends_with($key, '_count') && ! ($this->columnLabels[$key] ?? false)) {
                $relationPart = Str::headline(Str::beforeLast($key, '_count'));
                $value = __($relationPart) . ' (' . __('Count') . ')';
            } else {
                $value = __(Str::headline($this->columnLabels[$key] ?? $key));
            }
        });

        return $colLabels;
    }

    #[Renderless]
    public function getConfig(): array
    {
        return [
            'enabledCols' => $this->getEnabledCols(),
            'availableCols' => $this->getAvailableCols(),
            'colLabels' => $this->getColLabels(),
            'selectable' => $this->isSelectable,
            'aggregatable' => $this->getAggregatable(),
            'groupable' => $this->getGroupableCols(),
            'formatters' => $this->getFormatters(),
            'leftAppend' => $this->getLeftAppends(),
            'rightAppend' => $this->getRightAppends(),
            'topAppend' => $this->getTopAppends(),
            'bottomAppend' => $this->getBottomAppends(),
            'searchRoute' => $this->getSearchRoute(),
            'operatorLabels' => $this->getOperatorLabels(),
            'groupLabels' => $this->getGroupLabels(),
        ];
    }

    /**
     * Re-populate data for assertions in tests. Only call after loadData().
     */
    public function getDataForTesting(): array
    {
        if (empty($this->data) && $this->initialized) {
            $this->loadData();
        }

        return $this->data;
    }

    #[Renderless]
    public function getFormatters(): array
    {
        $formatters = [];
        foreach ($this->getIncludedRelations() as $loadedRelation) {
            $relationFormatters = method_exists($loadedRelation['model'], 'typeScriptAttributes')
                ? $loadedRelation['model']::typeScriptAttributes()
                : app($loadedRelation['model'])->getCasts();
            foreach ($loadedRelation['loaded_columns'] as $loadedColumn) {
                $formatters[$loadedColumn['loaded_as']] = $relationFormatters[$loadedColumn['column']] ?? null;
            }
        }

        return array_filter(array_merge($formatters, $this->formatters));
    }

    #[Renderless]
    public function getGroupLabels(): array
    {
        return [
            'entries' => __('entry') . '|' . __('entries'),
            'showing' => __('Showing'), 'to' => __('to'), 'of' => __('of'),
            'groups' => __('Groups'), 'noGrouping' => __('No grouping'),
            'empty' => __('(empty)'),
            'sum' => __('Sum'), 'avg' => __('Avg'), 'min' => __('Min'), 'max' => __('Max'), 'count' => __('Count'),
        ];
    }

    public function getIslandData(): array
    {
        return $this->getViewData();
    }

    #[Renderless]
    public function getOperatorLabels(): array
    {
        return [
            'like' => __('like'), 'not like' => __('not like'),
            'starts with' => __('starts with'), 'ends with' => __('ends with'),
            'contains' => __('contains'), 'does not contain' => __('does not contain'),
            'in' => __('in'), 'not in' => __('not in'),
            'is null' => __('is null'), 'is not null' => __('is not null'),
            'between' => __('between'), 'and' => __('and'),
            'Now' => __('Now'),
            'minutes' => __('Minutes'), 'hours' => __('Hours'), 'days' => __('Days'),
            'weeks' => __('Weeks'), 'months' => __('Months'), 'years' => __('Years'),
            'minute' => __('Minute'), 'hour' => __('Hour'), 'day' => __('Day'),
            'week' => __('Week'), 'month' => __('Month'), 'year' => __('Year'),
            'sum' => __('Sum'), 'avg' => __('Average'), 'min' => __('Minimum'), 'max' => __('Maximum'), 'count' => __('Count'),
            'Start of' => __('Start of'), 'End of' => __('End of'),
        ];
    }

    /**
     * @deprecated Use getActiveFilters() instead
     */
    public function getParsedTextFilters(): \Illuminate\Support\Collection
    {
        return collect($this->userFilters)
            ->flatten(1)
            ->filter(fn ($f) => is_array($f) && ($f['source'] ?? '') === 'text')
            ->map(function ($filter) {
                $displayValue = $filter['value'] ?? '';

                // Translate enum/state values for display
                if (in_array($filter['operator'], ['=', '!=']) && isset($this->filterValueLists[$filter['column']])) {
                    $label = collect($this->filterValueLists[$filter['column']])
                        ->firstWhere('value', $displayValue);
                    $displayValue = $label['label'] ?? $displayValue;
                }

                // Strip LIKE wildcards for display
                if ($filter['operator'] === 'like' && is_string($displayValue)) {
                    $displayValue = trim($displayValue, '%');
                }

                return [
                    'column' => $filter['column'],
                    'operator' => $filter['operator'],
                    'value' => $displayValue,
                ];
            })
            ->values();
    }

    public function getSidebarTabs(): array
    {
        $tabs = [];

        if ($this->isFilterable) {
            $tabs[] = [
                'id' => 'edit-filters',
                'label' => __('Filters'),
                'view' => 'tall-datatables::components.options.tabs.filters',
            ];
        }

        $tabs[] = [
            'id' => 'columns',
            'label' => __('Columns'),
            'view' => 'tall-datatables::components.options.tabs.columns',
        ];

        if ($this->aggregatable) {
            $tabs[] = [
                'id' => 'summarize',
                'label' => __('Summarize'),
                'view' => 'tall-datatables::components.options.tabs.summarize',
            ];
        }

        $tabs[] = [
            'id' => 'grouping',
            'label' => __('Group'),
            'view' => 'tall-datatables::components.options.tabs.grouping',
        ];

        if ($this->isExportable) {
            $tabs[] = [
                'id' => 'export',
                'label' => __('Export'),
                'view' => 'tall-datatables::components.options.tabs.export',
            ];
        }

        return array_merge($tabs, $this->getCustomSidebarTabs());
    }

    #[Renderless]
    public function gotoPage(int $page): void
    {
        $this->page = $page;
        $this->cacheState();
        $this->loadData();
    }

    public function kanbanLoadMore(string $lane): void
    {
        $perLane = $this->kanbanPerLane();
        $loaded = $this->kanbanLaneMeta[$lane]['loaded'] ?? $perLane;

        $this->kanbanLaneMeta[$lane]['loaded'] = $loaded + $perLane;
        $this->islandsHaveMounted = false;
        $this->loadData(forceRender: true);
    }

    public function kanbanMoveItem(int|string $id, string $targetLane): void
    {
        throw new BadMethodCallException('Override kanbanMoveItem() to handle drag & drop.');
    }

    public function loadData(bool $forceRender = false): void
    {
        $this->initialized = true;
        $this->dataLoadedThisRequest = true;
        $this->resolvedFormatters = null;
        $this->cachedViewData = null;
        $this->perPage = min($this->perPage, $this->maxPerPage());

        // Islands handle the DOM update — skip the full component re-render
        // to avoid sending 600KB+ of unchanged sidebar/modal HTML.
        // Full render is needed on initial mount (forceRender), when island
        // cache files are missing (e.g. after view:clear / deploy), or when
        // non-island parts (like thead) must update.
        $useIslands = request()->isMethod('POST')
            && ! $forceRender
            && $this->activeLayout !== 'kanban'
            && $this->islandCacheValid();

        // Groups and lanes are built over all matching rows, a page of search hits is not enough.
        $query = $this->buildSearch($this->isGrouped() || $this->activeLayout === 'kanban');
        $baseQuery = $query->clone();

        if ($this->isGrouped()) {
            $groupedData = $this->loadGroupedData($query);

            $this->setData([
                'groups' => $groupedData['groups'],
                'groups_pagination' => $groupedData['groups_pagination'],
                'data' => [],
                'total' => $baseQuery->toBase()->getCountForPagination(),
            ]);

            // only one page of groups is loaded, select all still covers every matching row
            $this->wildcardSelectTotal = (int) data_get($this->data, 'total', 0);

            $this->loadAggregates($baseQuery);

            $this->renderIslandsOrPage($useIslands);

            return;
        }

        $result = $this->getResultFromQuery($query);

        $resultIsEmpty = $result instanceof LengthAwarePaginator
            ? $result->isEmpty()
            : collect($result)->isEmpty();

        if ($resultIsEmpty && $this->page > 1) {
            $this->page = 1;
            $this->loadData();

            return;
        }

        $this->setData(is_array($result) ? $result : $result->toArray());
        // a filtered search only counts the hits of the page shown, select all covers every hit
        $this->wildcardSelectTotal = property_exists($query, 'scout_pagination') && $this->userFilters && ! isset($this->data['error'])
            ? $this->buildSearch(unpaginated: true)->toBase()->getCountForPagination()
            : (int) data_get($this->data, 'total', 0);

        if (in_array('*', $this->selected)) {
            $this->selected = ['*'];
        }

        $this->loadAggregates($baseQuery);

        if ($this->data['links'] ?? false) {
            array_pop($this->data['links']);
            array_shift($this->data['links']);
        }

        $this->renderIslandsOrPage($useIslands);
    }

    #[Renderless]
    public function loadFilter(array $properties): void
    {
        if (! $properties) {
            return;
        }

        if (! array_key_exists('userMultiSort', $properties)) {
            $this->userMultiSort = [];
        }

        if (array_key_exists('enabledCols', $properties) && is_array($properties['enabledCols'])) {
            $properties['enabledCols'] = array_values($properties['enabledCols']);
        }

        foreach ($properties as $property => $value) {
            if (! is_string($property) || ! $this->isLoadableProperty($property)) {
                continue;
            }

            $this->{$property} = $value;
        }

        if ($this->initialized) {
            $this->loadData();
        }
    }

    #[Renderless]
    public function loadMore(): void
    {
        $this->perPage = min($this->perPage * 2, $this->maxPerPage());
        $this->loadData();
    }

    public function placeholder(): View|Factory|Application
    {
        return view('tall-datatables::livewire.placeholder');
    }

    #[Renderless]
    public function reloadData(): void
    {
        $this->loadData();
    }

    #[Renderless]
    public function removeFilter(int $groupIndex, int $filterIndex): void
    {
        if (! isset($this->userFilters[$groupIndex][$filterIndex])) {
            return;
        }

        $filter = $this->userFilters[$groupIndex][$filterIndex];

        // If it's a text filter, also remove from textFilters
        if (($filter['source'] ?? '') === 'text') {
            foreach ($this->textFilters as $gIdx => $group) {
                if (is_array($group) && isset($group[$filter['column']])) {
                    unset($this->textFilters[$gIdx][$filter['column']]);
                    if (empty($this->textFilters[$gIdx])) {
                        unset($this->textFilters[$gIdx]);
                    }

                    break;
                }
            }
        }

        array_splice($this->userFilters[$groupIndex], $filterIndex, 1);

        // Remove empty groups
        if (empty($this->userFilters[$groupIndex])) {
            array_splice($this->userFilters, $groupIndex, 1);
            $this->dropTextFilterRow($groupIndex);
        }

        $this->userFilters = array_values($this->userFilters);
        $this->cacheState();
        $this->loadData();
    }

    #[Renderless]
    public function removeFilterGroup(int $groupIndex): void
    {
        if (! isset($this->userFilters[$groupIndex])) {
            return;
        }

        // Clean up textFilters for text-source filters in this group
        foreach ($this->userFilters[$groupIndex] as $filter) {
            if (($filter['source'] ?? '') === 'text') {
                if (isset($this->textFilters[$groupIndex][$filter['column']])) {
                    unset($this->textFilters[$groupIndex][$filter['column']]);
                }
            }
        }

        // Remove the userFilters group before re-indexing both arrays
        // to keep textFilters and userFilters indices aligned
        array_splice($this->userFilters, $groupIndex, 1);
        $this->userFilters = array_values($this->userFilters);
        $this->dropTextFilterRow($groupIndex);
        $this->cacheState();
        $this->loadData();
    }

    #[Renderless]
    public function removeTextFilterRow(int $groupIndex): void
    {
        $this->migrateTextFiltersIfNeeded();

        unset($this->textFilters[$groupIndex]);
        $this->textFilters = array_values($this->textFilters);

        $this->rebuildTextFilterGroup();
        $this->cacheState();
        $this->loadData();
    }

    public function setLayout(string $layout): void
    {
        if (! in_array($layout, $this->availableLayouts())) {
            return;
        }

        $this->activeLayout = $layout;
        $this->cachedViewData = null;
        $this->islandsHaveMounted = false;
        $this->cacheState();
        $this->loadData(forceRender: true);
    }

    #[Renderless]
    public function setPerPage(int $perPage): void
    {
        if ($perPage <= 0) {
            return;
        }

        if (($this->data['total'] ?? 0) > 0 && $this->page > $this->data['total'] / $perPage) {
            $this->page = (int) ceil($this->data['total'] / $perPage);
        }

        $this->perPage = $perPage;
        $this->cacheState();
        $this->loadData();
    }

    #[Renderless]
    public function setTextFilter(string $col, ?string $value, int $groupIndex = 0, int $valueIndex = 0): void
    {
        if ($this->isComputedColumn($col)) {
            return;
        }

        $this->migrateTextFiltersIfNeeded();

        if (! isset($this->textFilters[$groupIndex])) {
            $this->textFilters[$groupIndex] = [];
        }

        if ($valueIndex === 0 && ! is_array($this->textFilters[$groupIndex][$col] ?? null)) {
            // Single value (backwards compatible)
            if ($value !== null && $value !== '') {
                $this->textFilters[$groupIndex][$col] = $value;
            } else {
                unset($this->textFilters[$groupIndex][$col]);
            }
        } else {
            // Multi-value: ensure array
            $current = $this->textFilters[$groupIndex][$col] ?? [];
            if (! is_array($current)) {
                $current = [$current];
            }

            if ($value !== null && $value !== '') {
                $current[$valueIndex] = $value;
            } else {
                unset($current[$valueIndex]);
                $current = array_values($current);
            }

            if (empty($current)) {
                unset($this->textFilters[$groupIndex][$col]);
            } else {
                $this->textFilters[$groupIndex][$col] = count($current) === 1 ? $current[0] : $current;
            }
        }

        if (empty($this->textFilters[$groupIndex])) {
            unset($this->textFilters[$groupIndex]);
        }

        $this->rebuildTextFilterGroup();
        $this->cacheState();
        $this->loadData();
    }

    public function showSidebar(): void
    {
        $this->rendersSidebar = true;
    }

    #[Renderless]
    public function sortTable(string $col, bool $append = false): void
    {
        if ($col === '') {
            $this->userOrderBy = '';
            $this->userOrderAsc = true;
            $this->userMultiSort = [];
            $this->cacheState();
            $this->loadData();

            return;
        }

        if (! $this->isValidSortColumn($col)) {
            return;
        }

        if ($append) {
            if ($col === $this->userOrderBy) {
                $this->userOrderAsc = ! $this->userOrderAsc;
            } else {
                $existingIndex = collect($this->userMultiSort)
                    ->search(fn (array $sort) => $sort['column'] === $col);

                if ($existingIndex === false) {
                    $this->userMultiSort[] = ['column' => $col, 'asc' => true];
                } else {
                    if ($this->userMultiSort[$existingIndex]['asc']) {
                        $this->userMultiSort[$existingIndex]['asc'] = false;
                    } else {
                        array_splice($this->userMultiSort, $existingIndex, 1);
                        $this->userMultiSort = array_values($this->userMultiSort);
                    }
                }
            }
        } else {
            if ($this->userOrderBy === $col) {
                $this->userOrderAsc = ! $this->userOrderAsc;
            } else {
                $this->userOrderAsc = true;
            }
            $this->userOrderBy = $col;
            $this->userMultiSort = [];
        }

        $this->cacheState();
        $this->loadData();
    }

    public function startSearch(): void
    {
        $this->reset('selected');
        $this->page = 1;
        $this->kanbanLaneMeta = [];
        $this->islandsHaveMounted = false;
        $this->cacheState();
        $this->loadData();
    }

    #[Renderless]
    public function storeColWidths(array $colWidths): void
    {
        $this->colWidths = $colWidths;
        $this->cacheState();
    }

    /**
     * Livewire re-renders the island an action came from, and checks #[Renderless]
     * against "__dispatch" instead of the listener for events dispatched from inside
     * one. The rows are only loaded by loadData(), which renders its islands itself,
     * so that implicit render would send an empty body or skip a forced full render.
     */
    public function triggerImplicitIslandRender($name, $mode = 'morph', $mount = false): void
    {
        if ($mount) {
            parent::triggerImplicitIslandRender($name, $mode, $mount);
        }
    }

    public function updatedSearch(): void
    {
        $this->startSearch();
    }

    #[Renderless]
    public function updatedStickyCols(): void
    {
        if ($this->islandCacheValid()) {
            $this->renderIsland('body');
        }
    }

    #[Renderless]
    public function updatedUserFilters(): void
    {
        if ($this->loadingFilter) {
            $this->loadingFilter = false;

            return;
        }

        $this->applyUserFilters();
    }

    /**
     * Hook to add computed columns (e.g. avatar) before formatters are applied.
     * Override this instead of itemToArray() to ensure formatters work on your custom columns.
     */
    protected function augmentItemArray(array &$itemArray, Model $item): void {}

    protected function availableLayouts(): array
    {
        return ['table'];
    }

    protected function compileActions(string $type): array
    {
        if (isset($this->cachedActions[$type])) {
            return $this->cachedActions[$type];
        }

        $actions = [];
        $methodBaseName = 'get' . ucfirst($type) . 'Actions';

        foreach (class_uses_recursive(static::class) as $trait) {
            $method = $methodBaseName . class_basename($trait);
            if (method_exists($this, $method)) {
                $actions = array_merge($this->$method(), $actions);
            }
        }

        if (method_exists($this, $methodBaseName)) {
            $actions = array_merge($this->{$methodBaseName}(), $actions);
        }

        $this->cachedActions[$type] = $actions;

        return $actions;
    }

    protected function formatAggregates(array $aggregates): array
    {
        $registry = app(Formatters\FormatterRegistry::class);
        $customFormatters = $this->getFormatters();
        $model = app($this->getModel());
        $modelCasts = $model->getCasts();

        foreach ($aggregates as $type => $columns) {
            foreach ($columns as $col => $value) {
                $baseCol = str_contains($col, '.') ? last(explode('.', $col)) : $col;

                if (isset($customFormatters[$col]) && is_string($customFormatters[$col])) {
                    $formatter = $registry->resolve($customFormatters[$col]);
                } elseif (isset($customFormatters[$col]) && is_array($customFormatters[$col])) {
                    $formatter = $registry->resolveWithOptions($customFormatters[$col][0] ?? 'string', $customFormatters[$col][1] ?? []);
                } else {
                    $stringCasts = array_filter($modelCasts, 'is_string');
                    $formatter = $registry->resolveForColumn($baseCol, $stringCasts);
                }

                $display = $formatter->format($value, [
                    '_dbTimezone' => $this->getDatabaseTimezone(),
                    '_displayTimezone' => $this->getDisplayTimezone(),
                ]);
                $rawString = is_null($value) ? '' : (string) $value;

                if ($display !== e($rawString)) {
                    $aggregates[$type][$col] = ['raw' => $value, 'display' => $display];
                }
            }
        }

        return $aggregates;
    }

    protected function getAppends(): array
    {
        return $this->appends;
    }

    protected function getBottomAppends(): array
    {
        return [];
    }

    protected function getBuilder(Builder $builder): Builder
    {
        return $builder;
    }

    protected function getCellAttributes(): ComponentAttributeBag
    {
        return new ComponentAttributeBag();
    }

    protected function getComponentAttributes(): ComponentAttributeBag
    {
        return new ComponentAttributeBag();
    }

    protected function getCustomSidebarTabs(): array
    {
        return [];
    }

    protected function getDatabaseTimezone(): string
    {
        return config('app.timezone');
    }

    protected function getDisplayTimezone(): string
    {
        return config('app.timezone');
    }

    protected function getEnabledCols(): array
    {
        return $this->enabledCols;
    }

    protected function getIncludedRelations(): array
    {
        $baseModelInfo = SchemaInfo::forModel($this->getModel());
        $loadedRelations = [];

        foreach ($this->enabledCols as $enabledCol) {
            if (str_contains($enabledCol, '.')) {
                $explodedCol = explode('.', $enabledCol);
                $attribute = array_pop($explodedCol);
                $path = implode('.', array_map(fn ($relation) => Str::camel($relation), $explodedCol));
                $relation = $baseModelInfo->relation(Str::camel($path));
            } else {
                $attribute = $enabledCol;
                $path = 'self';
                $relation = null;
            }

            $loadedColumns = $loadedRelations[$path]['loaded_columns'] ?? [];
            $loadedColumns[$enabledCol] = ['column' => $attribute, 'loaded_as' => $enabledCol];
            $loadedRelations[$path] = [
                'model' => $relation?->related ?? $this->getModel(),
                'loaded_columns' => $loadedColumns,
                'type' => $relation?->type,
            ];
        }

        return $loadedRelations;
    }

    protected function getLayout(): string
    {
        if ($this->activeLayout && in_array($this->activeLayout, $this->availableLayouts())) {
            return match ($this->activeLayout) {
                'grid' => 'tall-datatables::layouts.grid',
                'kanban' => 'tall-datatables::layouts.kanban',
                default => 'tall-datatables::layouts.table',
            };
        }

        return 'tall-datatables::layouts.table';
    }

    protected function getLeftAppends(): array
    {
        return [];
    }

    protected function getModel(): string
    {
        return $this->model;
    }

    protected function getRightAppends(): array
    {
        return [];
    }

    protected function getRowAttributes(): ComponentAttributeBag
    {
        return new ComponentAttributeBag();
    }

    protected function getSearchRoute(): string
    {
        return config('tall-datatables.search_route')
            ? route(config('tall-datatables.search_route'), '')
            : '';
    }

    protected function getTableFields(): \Illuminate\Support\Collection
    {
        return SchemaInfo::forModel($this->getModel())
            ->attributes
            ->filter(fn (Attribute $attribute) => ! $attribute->virtual && ! $attribute->appended)
            ->when(
                $this->availableCols !== ['*'],
                fn ($attributes) => $attributes->whereIn('name', $this->availableCols)
            );
    }

    protected function getTableHeadColAttributes(): ComponentAttributeBag
    {
        return new ComponentAttributeBag();
    }

    protected function getTopAppends(): array
    {
        return [];
    }

    protected function getView(): string
    {
        return $this->view;
    }

    protected function getViewData(): array
    {
        if ($this->activeLayout === '') {
            $this->activeLayout = $this->availableLayouts()[0] ?? 'table';
        }

        if ($this->cachedViewData !== null) {
            return $this->cachedViewData;
        }

        $this->cachedViewData = [
            'searchable' => $this->getIsSearchable(),
            'componentAttributes' => $this->getComponentAttributes(),
            'eloquentEvents' => method_exists($this, 'getEloquentListeners')
                ? array_keys($this->getEloquentListeners())
                : [],
            'tableHeadColAttributes' => $this->getTableHeadColAttributes(),
            'selectAttributes' => $this->getSelectAttributes(),
            'rowAttributes' => $this->getRowAttributes(),
            'cellAttributes' => $this->getCellAttributes(),
            'rowActions' => $this->compileActions('row'),
            'tableActions' => $this->compileActions('table'),
            'selectedActions' => $this->compileActions('selected'),
            'modelName' => Str::headline(class_basename($this->getModel())),
            'showFilterInputs' => $this->showFilterInputs,
            'layout' => $this->getLayout(),
            'useWireNavigate' => $this->useWireNavigate,
            'colLabels' => $this->colLabels,
            'includeBefore' => $this->includeBefore,
            'includeAfter' => $this->includeAfter,
            'selectValue' => $this->getSelectValue(),
            'allowSoftDeletes' => $this->allowSoftDeletes(),
            'showRestoreButton' => $this->showRestoreButton(),
            'aggregatable' => $this->getAggregatable(),
            'isExportable' => $this->isExportable,
            'canSaveDefaultColumns' => $this->canSaveDefaultColumns(),
            'canShareFilters' => $this->canShareFilters(),
            'isSortable' => $this->isSortable(),
            'isResizable' => $this->isResizable(),
            'availableLayouts' => $this->availableLayouts(),
            'activeLayout' => $this->activeLayout,
            'kanbanColumn' => in_array('kanban', $this->availableLayouts()) ? $this->kanbanColumn() : null,
            'kanbanLanes' => in_array('kanban', $this->availableLayouts()) ? $this->resolveKanbanLanes() : null,
            'kanbanCardView' => in_array('kanban', $this->availableLayouts()) ? $this->kanbanCardView() : null,
            'leftAppend' => $this->getLeftAppends(),
            'rightAppend' => $this->getRightAppends(),
            'topAppend' => $this->getTopAppends(),
            'bottomAppend' => $this->getBottomAppends(),
        ];

        return $this->cachedViewData;
    }

    protected function isResizable(): bool
    {
        return true;
    }

    protected function kanbanCardView(): ?string
    {
        return null;
    }

    protected function kanbanColumn(): ?string
    {
        return null;
    }

    protected function kanbanLanes(): ?array
    {
        return null;
    }

    protected function kanbanPerLane(): int
    {
        return 50;
    }

    protected function maxPerPage(): int
    {
        return max((int) config('tall-datatables.max_per_page', 1000), 1);
    }

    protected function resolveKanbanLanes(): array
    {
        $lanes = $this->kanbanLanes();

        if ($lanes !== null) {
            return $lanes;
        }

        $column = $this->kanbanColumn();
        $valueList = $this->filterValueLists[$column] ?? [];

        $resolved = [];
        foreach ($valueList as $item) {
            $value = (string) ($item['value'] ?? '');
            $resolved[$value] = [
                'label' => $item['label'] ?? Str::headline($value),
                'color' => 'gray',
            ];
        }

        return $resolved;
    }

    protected function setData(array $data): void
    {
        $this->data = $data;
    }

    protected function showRestoreButton(): bool
    {
        return method_exists(static::class, 'restore');
    }

    /**
     * Remove the text filter row of a filter group that is gone and move the rows
     * behind it up by one, so both lists keep sharing their index.
     */
    private function dropTextFilterRow(int $groupIndex): void
    {
        $this->migrateTextFiltersIfNeeded();

        $rows = [];
        foreach ($this->textFilters as $index => $row) {
            if ($index === $groupIndex) {
                continue;
            }

            $rows[$index > $groupIndex ? $index - 1 : $index] = $row;
        }

        $this->textFilters = $rows;
    }

    private function islandCacheValid(): bool
    {
        $islands = $this->getIslands();

        if (empty($islands)) {
            return false;
        }

        foreach ($islands as $island) {
            if (empty($island['token'])) {
                continue;
            }

            $path = IslandCompiler::getCachedPathFromToken($island['token']);

            if (! file_exists($path)) {
                return false;
            }
        }

        return true;
    }

    private function isValidSortColumn(string $col): bool
    {
        // Allow wildcard sortable (all columns allowed) — validate against enabled cols
        if ($this->sortable === ['*']) {
            // For dot-notation (relation sorting), allow if it's in enabledCols
            if (str_contains($col, '.')) {
                return in_array($col, $this->enabledCols);
            }

            // Validate against the model's table columns
            return in_array($col, SchemaInfo::forModel($this->getModel())
                ->attributes
                ->pluck('name')
                ->toArray());
        }

        return in_array($col, $this->sortable);
    }

    private function loadAggregates(Builder $baseQuery): void
    {
        // a search shows no aggregates, so none are computed for it
        if ($this->search) {
            if ($this->aggregateEntries()) {
                $this->data['aggregates'] = [];
            }

            return;
        }

        if ($aggregates = $this->getAggregate($baseQuery)) {
            $this->data['aggregates'] = $this->formatAggregates($aggregates);
        }
    }

    private function migrateTextFiltersIfNeeded(): void
    {
        if (empty($this->textFilters)) {
            return;
        }

        // Detect old flat format: { 'column_name': 'value' } vs new: { 0: { 'column_name': 'value' } }
        $firstValue = reset($this->textFilters);
        if (is_string($firstValue) || is_null($firstValue)) {
            $this->textFilters = [array_filter($this->textFilters, fn ($v) => is_string($v) && $v !== '')];
            if (empty($this->textFilters[0])) {
                $this->textFilters = [];
            }
        }
    }

    private function rebuildTextFilterGroup(): void
    {
        $this->migrateTextFiltersIfNeeded();

        // Ensure at least one group exists
        if (empty($this->userFilters) || ! is_array($this->userFilters)) {
            $this->userFilters = [[]];
        }

        // Remove all existing text-source filters from all groups
        foreach ($this->userFilters as $groupIndex => $group) {
            if (! is_array($group)) {
                continue;
            }

            $this->userFilters[$groupIndex] = array_values(
                array_filter($group, fn ($f) => ($f['source'] ?? '') !== 'text')
            );
        }

        // Add text filters into their respective groups
        foreach ($this->textFilters as $groupIndex => $filtersInGroup) {
            if (! is_array($filtersInGroup)) {
                continue;
            }

            if (! isset($this->userFilters[$groupIndex])) {
                $this->userFilters[$groupIndex] = [];
            }

            foreach ($filtersInGroup as $col => $rawValue) {
                if ($rawValue === null || $rawValue === '') {
                    continue;
                }

                $values = is_array($rawValue) ? $rawValue : [$rawValue];
                foreach ($values as $singleValue) {
                    if ($singleValue === null || $singleValue === '') {
                        continue;
                    }

                    $parsed = $this->parseTextFilterValue($singleValue, $col);
                    $parsed['source'] = 'text';
                    $this->userFilters[$groupIndex][] = $parsed;
                }
            }
        }

        // Clean up empty groups
        $this->userFilters = array_values(
            array_filter($this->userFilters, fn ($g) => is_array($g) && ! empty($g))
        );
    }

    private function renderIslandsOrPage(bool $useIslands): void
    {
        $hasRelevance = collect($this->data['data'] ?? [])->contains(fn (array $record): bool => isset($record['_relevance']));

        if ($hasRelevance !== $this->hasRelevance) {
            $this->hasRelevance = $hasRelevance;
            $useIslands = false;
        }

        if (! $useIslands) {
            // The head changed or the island files are gone. A renderless call (column filter,
            // sorting, paging) would send neither page nor islands and leave the old rows standing.
            $this->islandsHaveMounted = false;
            store($this)->set('skipRender', false);
            parent::forceRender();

            return;
        }

        $this->skipRender();

        // Livewire bundles calls queued during a slow request into the next one, so one request
        // can reload several times. renderIsland() appends, which sent every stale render along
        // (100 rows x 56 cols, bundled 9 times, exhausted 256 MB): keep only the last one.
        $this->renderedIslandFragments = array_values(array_filter(
            $this->renderedIslandFragments,
            fn (string $fragment): bool => ! preg_match('/^<!--\[if FRAGMENT:type=island\|name=(body|footer|badges)\|/', $fragment)
        ));

        $this->renderIsland('body');
        $this->renderIsland('footer');
        $this->renderIsland('badges');
    }
}
