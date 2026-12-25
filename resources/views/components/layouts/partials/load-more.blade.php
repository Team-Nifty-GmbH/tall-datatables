@php
    $loadedRows = count($this->data['data'] ?? []);
    $totalRows = (int) ($this->data['total'] ?? 0);
    // loadMore() doubles perPage up to the configured cap, see DataTable::loadMore()
    $capReached = $this->perPage >= $this->maxPerPage();
@endphp
{{-- Groups bring their own pagination and load no flat rows, so there is nothing to load more of. --}}
@if ($this->isGrouped())
@elseif ($loadedRows < $totalRows && ! $capReached)
    <div x-intersect:enter="$wire.initialized && $wire.loadMore()" class="w-full">
        <x-button color="secondary" light flat loading="loadMore" delay="longer" class="w-full" :text="__('Load more')" wire:click="loadMore()" />
    </div>
@elseif ($loadedRows < $totalRows)
    {{-- Without this line a list cut off at the cap reads as complete. --}}
    <div class="w-full px-3 py-2.5 text-center text-sm text-gray-500 dark:text-gray-400">
        {{ __('Showing the first :count of :total rows. Narrow the search or the filters to see the rest.', ['count' => $loadedRows, 'total' => $totalRows]) }}
    </div>
@endif
