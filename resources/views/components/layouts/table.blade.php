@props([
    'hasHead' => true,
    'isFilterable' => true,
    'showFilterInputs' => true,
    'tableHeadColAttributes' => new \Illuminate\View\ComponentAttributeBag(),
    'selectAttributes' => new \Illuminate\View\ComponentAttributeBag(),
    'selectedActions' => [],
    'rowActions' => [],
    'rowAttributes' => new \Illuminate\View\ComponentAttributeBag(),
    'cellAttributes' => new \Illuminate\View\ComponentAttributeBag(),
    'hasInfiniteScroll' => false,
    'hasStickyCols' => true,
    'hasSidebar' => true,
    'useWireNavigate' => true,
    'isSelectable' => false,
    'selectValue' => 'record.id',
    'allowSoftDeletes' => false,
    'showRestoreButton' => false,
    'isSortable' => false,
    'isResizable' => false,
])
<div
    class="mt-3 flex flex-col"
    x-data="{ showSelectedActions: false }"
>
    {{-- The selected actions live in the filter row. A table without that row still lets rows be ticked, so they move up here. --}}
    @if ($isSelectable && $selectedActions && ! ($hasHead && $isFilterable && $showFilterInputs))
        <div class="flex pb-2">
            <x-tall-datatables::layouts.partials.selected-actions :selected-actions="$selectedActions" show-count />
        </div>
    @endif
    <div class="relative overflow-x-auto shadow-sm sm:rounded-lg">
        <table class="dark:bg-secondary-800 min-w-full border-collapse bg-white text-sm text-gray-500 dark:text-gray-50"
            x-effect="syncColWidths($el)"
        >
            @php
                $hasRelevance = $this->hasRelevance;
            @endphp
            <thead style="z-index: 9">
                @if ($hasHead)
                    <tr>
                        @if ($isSelectable)
                            <x-tall-datatables::table.head-cell class="w-10 px-0! py-0!">
                                <div class="flex items-center justify-center">
                                    <x-checkbox
                                        value="*"
                                        x-on:change="
                                            if ($event.target.checked) {
                                                $wire.selected = ['*'];
                                                $wire.wildcardSelectExcluded = [];
                                            } else {
                                                $wire.selected = [];
                                                $wire.wildcardSelectExcluded = [];
                                            }
                                        "
                                        :checked="in_array('*', $this->selected)"
                                        sm
                                    />
                                </div>
                            </x-tall-datatables::table.head-cell>
                        @else
                            <th class="max-w-0"></th>
                        @endif
                        @if ($hasRelevance)
                            <x-tall-datatables::table.head-cell class="w-16 whitespace-nowrap">{{ __('Score') }}</x-tall-datatables::table.head-cell>
                        @endif
                        @php
                            $stickyHeadClass = <<<'JS'
                                ($wire.stickyCols || []).includes(col) ? 'left-0 z-10 border-r' : ''
                            JS;

                            // Dragging a column pins its width and switches the
                            // table to the fixed layout, where the pinned number
                            // decides and the content cannot widen the column. A
                            // label too long for it would only make the heading
                            // row taller, so it is cut off there instead.
                            $pinnedHeadClass = <<<'JS'
                                Object.keys($wire.colWidths || {}).length !== 0 ? 'overflow-hidden text-ellipsis whitespace-nowrap' : ''
                            JS;

                            $headColClass = $this::$wrapColumnLabels
                                ? '[' . trim($stickyHeadClass) . ', ' . trim($pinnedHeadClass) . '].filter(Boolean).join(\' \')'
                                : trim($stickyHeadClass);
                        @endphp
                        <template x-for="col in $wire.enabledCols" x-bind:key="col">
                            <x-tall-datatables::table.head-cell
                                :wrap="$this::$wrapColumnLabels"
                                x-bind:class="{!! $headColClass !!}"
                                x-bind:data-column="col"
                                x-bind:aria-sort="$wire.userOrderBy === col ? ($wire.userOrderAsc ? 'ascending' : 'descending') : null"
                                x-bind:style="($wire.stickyCols || []).includes(col) ? 'z-index: 2' : 'z-index: 1'"
                                :attributes="$tableHeadColAttributes"
                            >
                                <div class="group flex items-center gap-1">
                                    <div
                                        class="flex flex-row items-center space-x-1.5"
                                        x-bind:class="($wire.sortable || []).includes(col) || ($wire.sortable || []).includes('*') ? 'cursor-pointer' : ''"
                                        x-on:click="(($wire.sortable || []).includes(col) || ($wire.sortable || []).includes('*')) && $wire.sortTable(col, $event.shiftKey)"
                                        {{-- A div takes no focus on its own: a sortable heading acts as a button for the keyboard too, the label keeps the look of the heading. --}}
                                        x-bind:role="($wire.sortable || []).includes(col) || ($wire.sortable || []).includes('*') ? 'button' : null"
                                        x-bind:tabindex="($wire.sortable || []).includes(col) || ($wire.sortable || []).includes('*') ? 0 : null"
                                        x-on:keydown.enter.prevent="(($wire.sortable || []).includes(col) || ($wire.sortable || []).includes('*')) && $wire.sortTable(col, $event.shiftKey)"
                                        x-on:keydown.space.prevent="(($wire.sortable || []).includes(col) || ($wire.sortable || []).includes('*')) && $wire.sortTable(col, $event.shiftKey)"
                                    >
                                        {{-- A cut off label has to stay readable somehow, so it names itself on hover. --}}
                                        <span
                                            @if ($this::$wrapColumnLabels)
                                                x-bind:title="($wire.colLabels || {})[col] || col.split('.').map(s => s.charAt(0).toUpperCase() + s.slice(1).replace(/_/g, ' ')).join(' → ')"
                                            @endif
                                            x-text="($wire.colLabels || {})[col] || col.split('.').map(s => s.charAt(0).toUpperCase() + s.slice(1).replace(/_/g, ' ')).join(' → ')"
                                        ></span>
                                        <template x-if="$wire.userOrderBy === col">
                                            <span class="flex items-center gap-0.5">
                                                <x-icon
                                                    name="chevron-up"
                                                    class="h-3 w-3 transition-all"
                                                    x-bind:class="$wire.userOrderAsc ? '' : 'rotate-180'"
                                                />
                                                <span
                                                    x-cloak
                                                    x-show="($wire.userMultiSort || []).length > 0"
                                                    class="text-xs text-gray-400"
                                                >1</span>
                                            </span>
                                        </template>
                                        <template x-for="(sort, sortIndex) in ($wire.userMultiSort || [])" x-bind:key="sort.column">
                                            <span x-cloak x-show="sort.column === col" class="flex items-center gap-0.5">
                                                <x-icon
                                                    name="chevron-up"
                                                    class="h-3 w-3 transition-all"
                                                    x-bind:class="sort.asc ? '' : 'rotate-180'"
                                                />
                                                <span class="text-xs text-gray-400" x-text="sortIndex + 2"></span>
                                            </span>
                                        </template>
                                    </div>
                                    @if ($hasStickyCols)
                                        <button
                                            type="button"
                                            class="h-3.5 w-3.5 shrink-0 cursor-pointer opacity-0 group-hover:opacity-100 focus-visible:opacity-100 [@media(pointer:coarse)]:opacity-100 transition-opacity"
                                            x-bind:class="($wire.stickyCols || []).includes(col) && 'opacity-100!'"
                                            x-bind:aria-pressed="($wire.stickyCols || []).includes(col).toString()"
                                            aria-label="{{ __('Pin column') }}"
                                            title="{{ __('Pin column') }}"
                                                x-on:click="
                                                    let cols = [...($wire.stickyCols || [])];
                                                    if (cols.includes(col)) {
                                                        cols = cols.filter(c => c !== col);
                                                    } else {
                                                        cols.push(col);
                                                    }
                                                    $wire.stickyCols = cols;
                                                "
                                        >
                                            <svg
                                                class="text-gray-300 hover:text-gray-500 transition-colors"
                                                x-bind:class="($wire.stickyCols || []).includes(col) ? 'text-primary-500! hover:text-primary-600!' : ''"
                                                xmlns="http://www.w3.org/2000/svg"
                                                width="100%"
                                                height="100%"
                                                fill="currentColor"
                                                viewBox="0 0 256 256"
                                            >
                                                <path
                                                    d="M235.32,81.37,174.63,20.69a16,16,0,0,0-22.63,0L98.37,74.49c-10.66-3.34-35-7.37-60.4,13.14a16,16,0,0,0-1.29,23.78L85,159.71,42.34,202.34a8,8,0,0,0,11.32,11.32L96.29,171l48.29,48.29A16,16,0,0,0,155.9,224c.38,0,.75,0,1.13,0a15.93,15.93,0,0,0,11.64-6.33c19.64-26.1,17.75-47.32,13.19-60L235.33,104A16,16,0,0,0,235.32,81.37ZM224,92.69h0l-57.27,57.46a8,8,0,0,0-1.49,9.22c9.46,18.93-1.8,38.59-9.34,48.62L48,100.08c12.08-9.74,23.64-12.31,32.48-12.31A40.13,40.13,0,0,1,96.81,91a8,8,0,0,0,9.25-1.51L163.32,32,224,92.68Z"
                                                ></path>
                                            </svg>
                                        </button>
                                    @endif
                                    @if ($isFilterable && ! $showFilterInputs)
                                        <button
                                            type="button"
                                            class="cursor-pointer"
                                            aria-label="{{ __('Filters') }}"
                                            title="{{ __('Filters') }}"
                                            x-on:click="$wire.showSidebar().then(() => {$tsui.open.slide('data-table-sidebar-' + $wire.id.toLowerCase());})"
                                        >
                                            <x-icon
                                                name="funnel"
                                                class="h-4 w-4"
                                                wire:target="showSidebar"
                                                wire:loading.class="animate-spin"
                                            />
                                        </button>
                                    @endif
                                </div>
                                @if ($isResizable)
                                    {{--
                                        A hand on a mouse does not land on a
                                        hairline, and a list read at seventy
                                        percent zoom gets less than one device
                                        pixel per CSS pixel, so the four pixels
                                        this used to be were not a small target
                                        but an unreachable one, and the drag
                                        read as a feature that was not there.

                                        It stays inside the cell rather than
                                        straddling the border: a column with a
                                        pinned width has its cell clipped, and
                                        anything hanging over the edge would be
                                        cut off. Ten pixels still fall entirely
                                        within the cell's right padding, so no
                                        label is ever covered.
                                    --}}
                                    <div
                                        class="absolute right-0 top-0 bottom-0 w-2.5 cursor-col-resize hover:bg-primary-400 transition-colors"
                                        x-on:mousedown="startResize($event, col)"
                                    ></div>
                                @endif
                            </x-tall-datatables::table.head-cell>
                        </template>
                        @if ($rowActions)
                            <x-tall-datatables::table.head-cell class="w-[1%]">
                                {{ __('Actions') }}
                            </x-tall-datatables::table.head-cell>
                        @endif
                        @if ($hasSidebar)
                            <x-tall-datatables::table.head-cell
                                class="dark:bg-secondary-800 sticky right-0 flex w-4 flex-row-reverse bg-white py-0! shadow-inner"
                            >
                                <div class="flex w-full flex-row-reverse items-center">
                                    <x-button
                                        color="secondary"
                                        flat
                                        sm
                                        loading="showSidebar"
                                        icon="cog-6-tooth"
                                        :title="__('Table settings')"
                                        :aria-label="__('Table settings')"
                                        x-on:click="$wire.showSidebar().then(() => {$tsui.open.slide('data-table-sidebar-' + $wire.id.toLowerCase());})"
                                    />
                                </div>
                            </x-tall-datatables::table.head-cell>
                        @endif
                    </tr>
                    @if ($isFilterable && $showFilterInputs)
                        @php
                            // The host may let this row float over the table body
                            // together with the column labels, so the cells mix the
                            // former half transparent tint into a solid colour.
                            $filterCellBackground = 'bg-[color-mix(in_oklab,var(--color-gray-50)_50%,var(--color-white))] dark:bg-[color-mix(in_oklab,var(--color-secondary-700)_30%,var(--color-secondary-800))]';
                        @endphp
                        <template x-for="(rowIndex, i) in textFilterRows" x-bind:key="'filter-row-' + rowIndex">
                            <tr>
                                <td class="border-b border-gray-100 {{ $filterCellBackground }} px-1 py-0 dark:border-secondary-700/50">
                                    <template x-if="i === 0">
                                        <x-tall-datatables::layouts.partials.selected-actions :selected-actions="$selectedActions" />
                                    </template>
                                    <template x-if="i > 0">
                                        <div class="flex items-center justify-center">
                                            <span class="text-xs font-medium text-emerald-600 dark:text-emerald-400">{{ __('or') }}</span>
                                        </div>
                                    </template>
                                </td>
                                {{-- Alpine cloned this row from its template, so a morph of the template never reaches it. --}}
                                <template x-if="$wire.hasRelevance">
                                    <td class="border-b border-l border-gray-100 {{ $filterCellBackground }} px-0 py-0 dark:border-secondary-700/50"></td>
                                </template>
                                <template x-for="col in $wire.enabledCols" x-bind:key="'filter-' + rowIndex + '-' + col">
                                    <td
                                        class="group/cell border-b border-l border-gray-100 {{ $filterCellBackground }} px-0 py-0 dark:border-secondary-700/50"
                                        x-bind:class="($wire.stickyCols || []).includes(col) ? 'sticky left-0 border-r' : ''"
                                        x-bind:style="($wire.stickyCols || []).includes(col) ? 'z-index: 2' : ''"
                                    >
                                        <template x-if="!($wire.filterValueLists || {})[col] && !($wire.unfilterableCols || []).includes(col)">
                                            <div>
                                                <template x-for="(_, vi) in Array.from({length: getInputCount(rowIndex, col)})" x-bind:key="'vi-' + vi">
                                                    <div class="flex items-center" x-bind:class="vi > 0 && 'border-t border-gray-100 dark:border-secondary-700/50'">
                                                        {{-- With a password input anywhere on the page, Chrome fills the saved user name into the text input before it and ignores autocomplete="off". It leaves one time codes alone, the data attributes keep password managers from offering one. --}}
                                                        <input
                                                            type="search"
                                                            autocomplete="one-time-code"
                                                            data-1p-ignore
                                                            data-bwignore
                                                            data-lpignore="true"
                                                            class="min-w-0 flex-1 border-0 bg-transparent px-3 py-1 text-sm text-gray-600 placeholder-gray-300 outline-none focus:ring-0 dark:text-gray-300 dark:placeholder-gray-600"
                                                            x-bind:aria-label="($wire.colLabels || {})[col] || col"
                                                            x-bind:placeholder="vi === 0 ? '…' : '{{ __('and') }}…'"
                                                            x-init="$el.value = getTextFilterValue(rowIndex, col, vi)"
                                                            x-effect="if (document.activeElement !== $el) $el.value = getTextFilterValue(rowIndex, col, vi)"
                                                            x-on:input.debounce.500ms="$wire.setTextFilter(col, $event.target.value, rowIndex, vi)"
                                                        />
                                                        <template x-if="getTextFilterValue(rowIndex, col, vi)">
                                                            <button
                                                                type="button"
                                                                class="shrink-0 cursor-pointer px-1 text-gray-400 transition-colors hover:text-emerald-500"
                                                                x-on:click="addColumnInput(rowIndex, col)"
                                                                title="{{ __('Add AND condition') }}"
                                                                aria-label="{{ __('Add AND condition') }}"
                                                            >
                                                                <x-icon name="plus" class="h-3.5 w-3.5" />
                                                            </button>
                                                        </template>
                                                        <template x-if="vi > 0">
                                                            <button
                                                                type="button"
                                                                class="shrink-0 cursor-pointer px-1 text-gray-400 transition-colors hover:text-red-500"
                                                                x-on:click="removeColumnInput(rowIndex, col, vi)"
                                                                title="{{ __('Remove AND condition') }}"
                                                                aria-label="{{ __('Remove AND condition') }}"
                                                            >
                                                                <x-icon name="x-mark" class="h-3.5 w-3.5" />
                                                            </button>
                                                        </template>
                                                    </div>
                                                </template>
                                            </div>
                                        </template>
                                        <template x-if="($wire.filterValueLists || {})[col] && !($wire.unfilterableCols || []).includes(col)">
                                            <div
                                                x-data="{
                                                    negated: ((($wire.textFilters || {})[rowIndex] || {})[col] || '').toString().startsWith('!'),
                                                    getStoredValue() {
                                                        let v = (($wire.textFilters || {})[rowIndex] || {})[col] || '';
                                                        return v.toString().startsWith('!') ? v.toString().substring(1) : v.toString();
                                                    }
                                                }"
                                                x-effect="if (!(($wire.textFilters || {})[rowIndex] || {})[col]) { negated = false; const sel = $el.querySelector('select'); if (sel) sel.value = ''; }"
                                                class="flex items-center"
                                            >
                                                <select
                                                    class="min-w-0 flex-1 border-0 bg-transparent px-3 py-1 text-sm text-gray-600 outline-none focus:ring-0 dark:text-gray-300"
                                                    x-bind:aria-label="($wire.colLabels || {})[col] || col"
                                                    x-init="$nextTick(() => $el.value = getStoredValue())"
                                                    x-on:change="$wire.setTextFilter(col, $event.target.value ? (negated ? '!' : '') + $event.target.value : '', rowIndex)"
                                                >
                                                    <option value=""></option>
                                                    <template x-for="item in ($wire.filterValueLists || {})[col]" x-bind:key="item.value">
                                                        <option x-bind:value="item.value" x-text="item.label"></option>
                                                    </template>
                                                </select>
                                                <button
                                                    type="button"
                                                    class="mr-1 shrink-0 cursor-pointer rounded px-1 text-xs font-bold transition-colors"
                                                    {{-- The sign changes with the state and the active one is filled, colour alone does not tell the two apart. --}}
                                                    x-bind:class="negated ? 'bg-red-500 text-white dark:bg-red-600' : 'text-gray-400 hover:text-gray-600 dark:text-gray-500 dark:hover:text-gray-300'"
                                                    x-bind:aria-pressed="negated.toString()"
                                                    x-on:click="
                                                        negated = !negated;
                                                        let sel = $el.parentElement.querySelector('select');
                                                        if (sel && sel.value) {
                                                            $wire.setTextFilter(col, (negated ? '!' : '') + sel.value, rowIndex);
                                                        }
                                                    "
                                                    aria-label="{{ __('Negate filter') }}"
                                                    x-bind:title="negated ? {{ \Illuminate\Support\Js::from(__('Is not')) }} : {{ \Illuminate\Support\Js::from(__('Is')) }}"
                                                    x-text="negated ? '≠' : '='"
                                                ></button>
                                            </div>
                                        </template>
                                    </td>
                                </template>
                                @if ($rowActions)
                                    <td class="border-b border-gray-100 {{ $filterCellBackground }} dark:border-secondary-700/50"></td>
                                @endif
                                @if ($hasSidebar)
                                    <td class="sticky right-0 border-b border-gray-100 {{ $filterCellBackground }} dark:border-secondary-700/50">
                                        <div class="flex items-center justify-end gap-0.5 px-1">
                                            <template x-if="i === 0">
                                                <button
                                                    type="button"
                                                    x-on:click="addTextFilterRow()"
                                                    class="cursor-pointer rounded p-0.5 text-gray-400 transition-colors hover:text-emerald-500"
                                                    title="{{ __('Add OR filter row') }}"
                                                    aria-label="{{ __('Add OR filter row') }}"
                                                >
                                                    <x-icon name="plus" class="h-4 w-4" />
                                                </button>
                                            </template>
                                            <template x-if="i > 0">
                                                <button
                                                    type="button"
                                                    x-on:click="removeTextFilterRow(rowIndex)"
                                                    class="cursor-pointer rounded p-0.5 text-gray-400 transition-colors hover:text-red-500"
                                                    title="{{ __('Remove OR filter row') }}"
                                                    aria-label="{{ __('Remove OR filter row') }}"
                                                >
                                                    <x-icon name="x-mark" class="h-4 w-4" />
                                                </button>
                                            </template>
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        </template>
                    @endif
                @endif
            </thead>
            {{-- isSortable is a static value (set at class level via isSortable()), not reactive --}}
            {{-- The position counts the records only: Sortable's own $position includes the loading row and is one too high --}}
            <tbody class="relative" @if($isSortable && !$this->isGrouped()) x-sort="$wire.sortRows($item, Array.from($el.querySelectorAll(':scope > [x-sort\\:item]')).findIndex(row => row.getAttribute('x-sort:item') == $item))" @endif>
                <tr
                    wire:loading.delay.shorter
                    wire:target.except="storeColLayout"
                    x-cloak
                    class="absolute top-0 right-0 bottom-0 left-0 z-10"
                >
                    <td>
                        <div class="absolute inset-0 flex items-center justify-center bg-white/50 dark:bg-secondary-800/50">
                            <svg class="h-8 w-8 animate-spin text-primary-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                        </div>
                    </td>
                </tr>
                @island(name: 'body')
                @php extract($this->getIslandData()); @endphp
                @php
                    $hasRelevance = $this->hasRelevance;
                    // A colspan past the real column count adds empty columns, and once the
                    // stored widths fix the layout those take the leftover width on the right.
                    $colCount = 1 + (int) $hasRelevance + count($this->enabledCols) + ($rowActions || ($showRestoreButton && $allowSoftDeletes) ? 1 : 0) + ($hasSidebar ? 1 : 0);
                @endphp
                @if (! $this->initialized)
                    <tr>
                        <td colspan="{{ $colCount }}" class="h-24 w-24 p-8"></td>
                    </tr>
                @elseif ($this->data['error'] ?? false)
                    <tr>
                        <td colspan="{{ $colCount }}" class="p-8">
                            <x-tall-datatables::layouts.partials.load-error />
                        </td>
                    </tr>
                @elseif ($this->isGrouped())
                    @if (empty($this->data['groups'] ?? []))
                        <tr>
                            <td colspan="{{ $colCount }}" class="h-24 w-24 p-8">
                                <div class="flex w-full flex-col items-center dark:text-gray-50">
                                    <x-icon outline name="{{ $this->positiveEmptyState ? 'face-smile' : 'face-frown' }}" class="m-auto h-24 w-24" />
                                    <div class="text-center">{{ $this->positiveEmptyState ? __('All clear!') : __('No data found') }}</div>
                                </div>
                            </td>
                        </tr>
                    @else
                        <x-tall-datatables::layouts.partials.table-groups
                            :is-selectable="$isSelectable"
                            :select-value="$selectValue"
                            :select-attributes="$selectAttributes"
                            :row-attributes="$rowAttributes"
                            :cell-attributes="$cellAttributes"
                            :allow-soft-deletes="$allowSoftDeletes"
                            :use-wire-navigate="$useWireNavigate"
                            :row-actions="$rowActions"
                            :show-restore-button="$showRestoreButton"
                            :has-sidebar="$hasSidebar"
                            :col-count="$colCount"
                        />
                    @endif
                @elseif (empty($this->data['data'] ?? []))
                    <tr>
                        <td colspan="{{ $colCount }}" class="h-24 w-24 p-8">
                            <div class="flex w-full flex-col items-center dark:text-gray-50">
                                <x-icon outline name="{{ $this->positiveEmptyState ? 'face-smile' : 'face-frown' }}" class="m-auto h-24 w-24" />
                                <div class="text-center">{{ $this->positiveEmptyState ? __('All clear!') : __('No data found') }}</div>
                            </div>
                        </td>
                    </tr>
                @else
                    @foreach ($this->data['data'] ?? [] as $index => $record)
                        <x-tall-datatables::layouts.partials.table-row
                            :record="$record"
                            :index="$index"
                            :is-selectable="$isSelectable"
                            :has-relevance="$hasRelevance"
                            :select-value="$selectValue"
                            :select-attributes="$selectAttributes"
                            :row-attributes="$rowAttributes"
                            :cell-attributes="$cellAttributes"
                            :allow-soft-deletes="$allowSoftDeletes"
                            :use-wire-navigate="$useWireNavigate"
                            :row-actions="$rowActions"
                            :show-restore-button="$showRestoreButton"
                            :has-sidebar="$hasSidebar"
                            :is-sortable="$isSortable"
                            :left-append="$leftAppend ?? []"
                            :right-append="$rightAppend ?? []"
                            :top-append="$topAppend ?? []"
                            :bottom-append="$bottomAppend ?? []"
                        />
                    @endforeach
                @endif
                @endisland
            </tbody>
            <tfoot>
                @island(name: 'footer')
                @php extract($this->getIslandData()); @endphp
                @php
                    $colCount = 1 + (int) $this->hasRelevance + count($this->enabledCols) + ($rowActions || ($showRestoreButton && $allowSoftDeletes) ? 1 : 0) + ($hasSidebar ? 1 : 0);
                @endphp
                @if (! empty($this->data['aggregates'] ?? []))
                    @foreach ($this->data['aggregates'] as $name => $aggregate)
                        <tr class="dark:bg-secondary-800 bg-gray-50/50 text-sm text-gray-500 dark:text-gray-400">
                            <td class="border-t border-gray-100 px-3 py-2.5 font-medium whitespace-nowrap dark:border-secondary-700/50">
                                {{ $this->getGroupLabels()[$name] ?? \Illuminate\Support\Str::headline($name) }}
                            </td>
                            @foreach ($this->enabledCols as $col)
                                <td class="border-t border-gray-100 px-3 py-2.5 whitespace-nowrap dark:border-secondary-700/50">
                                    <span class="font-medium">
                                        @if (is_array($aggregate[$col] ?? null) && isset($aggregate[$col]['display']))
                                            {!! $aggregate[$col]['display'] !!}
                                        @else
                                            {{ $aggregate[$col] ?? '' }}
                                        @endif
                                    </span>
                                </td>
                            @endforeach
                            @if ($hasSidebar)
                                <td class="border-t border-gray-100 px-3 py-2.5 whitespace-nowrap dark:border-secondary-700/50"></td>
                            @endif
                            @if ($rowActions)
                                <td class="border-t border-gray-100 px-3 py-2.5 whitespace-nowrap dark:border-secondary-700/50"></td>
                            @endif
                        </tr>
                    @endforeach
                @endif
                @if (! $hasInfiniteScroll)
                    @if (isset($this->data['current_page']))
                        <tr>
                            <td colspan="{{ $colCount }}">
                                <x-tall-datatables::pagination />
                            </td>
                        </tr>
                    @endif
                @else
                    <tr>
                        <td x-intersect:enter="$wire.initialized && $wire.loadMore()" colspan="{{ $colCount }}">
                            <x-button color="secondary" light flat loading="loadMore" delay="longer" class="w-full" :text="__('Loading...')" />
                        </td>
                    </tr>
                @endif
                @endisland
            </tfoot>
        </table>
    </div>
</div>
