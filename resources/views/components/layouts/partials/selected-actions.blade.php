@props([
    'selectedActions' => [],
    'showCount' => false,
])
@php
    $selectedCount = <<<'JS'
        ($wire.selected.includes('*') ? Math.max((($wire.data || {}).total || 0) - $wire.wildcardSelectExcluded.length, 0) : $wire.selected.length)
    JS;
    $selectedCountLabel = \Illuminate\Support\Js::from(__(':count selected')) . ".replace(':count', " . trim($selectedCount) . ')';
@endphp
<div
    class="relative flex items-center justify-center gap-2"
    x-data="{ showSelectedActions: false }"
    x-cloak
    x-show="$wire.selected.length > 0"
>
    <x-button
        x-ref="selectedActionsButton"
        color="secondary"
        flat
        sm
        icon="chevron-down"
        :title="__('Actions for selected rows')"
        :aria-label="__('Actions for selected rows')"
        x-on:click="showSelectedActions = !showSelectedActions"
    />
    @if ($showCount)
        <span class="text-sm text-gray-600 dark:text-gray-300" x-text="{{ $selectedCountLabel }}"></span>
    @endif

    <template x-teleport="body">
        <div
            x-show="showSelectedActions"
            x-anchor.bottom-start="$refs.selectedActionsButton"
            x-on:click.outside="showSelectedActions = false"
            x-transition:enter="transition duration-200 ease-out"
            x-transition:enter-start="scale-95 opacity-0"
            x-transition:enter-end="scale-100 opacity-100"
            x-transition:leave="transition duration-75 ease-in"
            x-transition:leave-start="scale-100 opacity-100"
            x-transition:leave-end="scale-95 opacity-0"
            style="z-index: 3 "
            {{-- Many actions make the menu taller than the room above or below the button, the anchor only flips it, so it scrolls within the larger side instead of being cut off by the window. --}}
            x-bind:style="showSelectedActions && { maxHeight: (() => { const rect = $refs.selectedActionsButton.getBoundingClientRect(); return Math.max(window.innerHeight - rect.bottom, rect.top) - 16 + 'px'; })() }"
            class="mt-1 min-w-48 overflow-y-auto"
            x-cloak
        >
            <x-card x-on:click="showSelectedActions = false;">
                <div class="flex flex-col gap-1.5">
                    {{-- A bulk action also hits rows that are not on screen, so the menu says how many it is about to touch. --}}
                    <div class="text-xs text-gray-500 dark:text-gray-400" x-text="{{ $selectedCountLabel }}"></div>
                    @foreach ($selectedActions as $action)
                        {{ $action }}
                    @endforeach
                </div>
            </x-card>
        </div>
    </template>
</div>
