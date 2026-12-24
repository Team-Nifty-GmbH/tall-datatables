@props([
    'isSelectable' => false,
    'selectValue' => 'record.id',
    'selectAttributes' => new \Illuminate\View\ComponentAttributeBag(),
    'rowAttributes' => new \Illuminate\View\ComponentAttributeBag(),
    'cellAttributes' => new \Illuminate\View\ComponentAttributeBag(),
    'allowSoftDeletes' => false,
    'useWireNavigate' => true,
    'rowActions' => [],
    'showRestoreButton' => false,
    'hasSidebar' => true,
    'colCount' => 1,
])
@php
    $groups = $this->data['groups'] ?? [];
    $enabledCols = $this->enabledCols;
    $modelKeyName = $this->modelKeyName;
@endphp
@foreach ($groups as $group)
    {{-- Group header row --}}
    <tr
        wire:key="group-header-{{ $group['key'] }}"
        class="dark:bg-secondary-800 cursor-pointer bg-gray-50 hover:bg-gray-100 dark:hover:bg-secondary-700/50 transition-colors"
        wire:click="toggleGroup('{{ $group['key'] }}')"
    >
        <td colspan="{{ $colCount }}" class="border-b border-gray-100 px-3 py-2.5 dark:border-secondary-700/50">
            <div class="flex items-center justify-between">
                {{-- The click belongs to the whole row. The button is what the keyboard reaches, its click bubbles up to the row. --}}
                <button
                    type="button"
                    class="flex cursor-pointer items-center gap-2 text-left"
                    aria-expanded="{{ $group['expanded'] ? 'true' : 'false' }}"
                >
                    <x-icon
                        name="chevron-right"
                        class="h-4 w-4 transition-transform {{ $group['expanded'] ? 'rotate-90' : '' }}"
                    />
                    <span class="font-semibold text-gray-700 dark:text-gray-200">
                        {{ $group['label'] }}
                    </span>
                    <x-badge flat color="gray" :text="(string) $group['count']" />
                </button>
                @if (! empty($group['aggregates']))
                    <div class="flex flex-wrap gap-x-3 gap-y-1 text-xs text-gray-500 dark:text-gray-400">
                        @foreach ($group['aggregates'] as $type => $values)
                            @foreach ($values as $col => $value)
                                <span>
                                    <span class="font-medium">{{ __(ucfirst($type)) }}</span>
                                    {{ $this->colLabels[$col] ?? \Illuminate\Support\Str::headline($col) }}:
                                    {!! is_array($value) ? ($value['display'] ?? e($value['raw'] ?? '')) : e($value) !!}
                                </span>
                            @endforeach
                        @endforeach
                    </div>
                @endif
            </div>
        </td>
    </tr>

    {{-- Group data rows (when expanded) --}}
    @if ($group['expanded'] && ! empty($group['data']))
        @foreach ($group['data'] as $index => $record)
            <tr
                wire:key="group-row-{{ $group['key'] }}-{{ $record[$modelKeyName] ?? $index }}"
                x-data="{ record: {{ json_encode($record) }} }"
                x-on:click="$dispatch('data-table-row-clicked', {record})"
                @if($allowSoftDeletes && ($record['deleted_at'] ?? null)) class="opacity-50" @endif
                {{ $rowAttributes->merge(['class' => 'hover:bg-gray-50 dark:hover:bg-secondary-900/50 transition-colors']) }}
            >
                @if ($isSelectable)
                    <td
                        class="border-b border-gray-100 px-3 py-2.5 text-sm whitespace-nowrap dark:border-secondary-700"
                    >
                        <div
                            {{ $selectAttributes->merge(['class' => 'flex justify-center']) }}
                        >
                            @php $recordKey = json_encode($record[$modelKeyName] ?? $index); @endphp
                            {{-- same input as the flat row: it knows the select all wildcard, wire:model on "selected" does not --}}
                            <input
                                type="checkbox"
                                class="form-checkbox dark:border-dark-600/50 border-1 dark:bg-dark-800 rounded border-gray-200 bg-white ring-0 ring-offset-0 focus:ring-0 focus:ring-offset-0 h-4 w-4 text-primary-500 focus:ring-primary-500 dark:ring-offset-dark-900"
                                x-on:click.stop="$wire.toggleSelected({{ $recordKey }})"
                                x-bind:checked="$wire.selected.includes('*') ? !$wire.wildcardSelectExcluded.includes({{ $recordKey }}) : $wire.selected.includes({{ $recordKey }})"
                            />
                        </div>
                    </td>
                @else
                    <td
                        class="max-w-0 border-b border-gray-100 text-sm whitespace-nowrap dark:border-secondary-700"
                    ></td>
                @endif
                @foreach ($enabledCols as $col)
                    {{-- bound through Alpine like the head and filter cells, so toggling a sticky column takes effect without a re-render --}}
                    <x-tall-datatables::table.cell
                        :use-wire-navigate="$useWireNavigate"
                        :data-column="$col"
                        x-bind:class="($wire.stickyCols || []).includes({{ \Illuminate\Support\Js::from($col) }}) ? 'sticky left-0 border-r bg-white dark:bg-secondary-800 dark:text-gray-50' : ''"
                        x-bind:style="($wire.stickyCols || []).includes({{ \Illuminate\Support\Js::from($col) }}) ? 'z-index: 2' : ''"
                        :href="(($allowSoftDeletes && ($record['deleted_at'] ?? null)) ? null : ($record['href'] ?? null))"
                    >
                        @if (is_array($record[$col] ?? null) && isset($record[$col]['display']))
                            {!! $record[$col]['display'] !!}
                        @elseif (is_array($record[$col] ?? null) && isset($record[$col]['raw']))
                            {{ $record[$col]['raw'] }}
                        @else
                            {{ $record[$col] ?? '' }}
                        @endif
                    </x-tall-datatables::table.cell>
                @endforeach
                @if ($rowActions || ($showRestoreButton && $allowSoftDeletes))
                    <td
                        x-on:click.stop
                        class="border-b border-gray-100 px-3 py-2.5 whitespace-nowrap dark:border-secondary-700"
                    >
                        @if (! ($allowSoftDeletes && ($record['deleted_at'] ?? null)))
                            <div class="flex gap-1.5">
                                @foreach ($rowActions as $rowAction)
                                    {{ $rowAction }}
                                @endforeach
                            </div>
                        @endif
                        @if ($showRestoreButton && $allowSoftDeletes && ($record['deleted_at'] ?? null))
                            <div class="flex gap-1.5">
                                <x-button
                                    color="indigo"
                                    :text="__('Restore')"
                                    wire:click="restore({{ $record[$modelKeyName] ?? 0 }})"
                                />
                            </div>
                        @endif
                    </td>
                @endif

                @if ($hasSidebar)
                    <td
                        class="table-cell border-b border-gray-100 px-3 py-2.5 text-sm whitespace-nowrap dark:border-secondary-700"
                    ></td>
                @endif
            </tr>
        @endforeach

        {{-- Group pagination --}}
        @if ($group['pagination'] && $group['pagination']['last_page'] > 1)
            <tr wire:key="group-pagination-{{ $group['key'] }}">
                <td colspan="{{ $colCount }}" class="border-b border-gray-100 px-3 py-2 dark:border-secondary-700">
                    <div class="flex items-center justify-between text-sm text-gray-500 dark:text-gray-400">
                        <span>
                            {{ __('Showing') }} {{ $group['pagination']['from'] ?? 0 }}
                            {{ __('to') }} {{ $group['pagination']['to'] ?? 0 }}
                            {{ __('of') }} {{ $group['pagination']['total'] ?? 0 }}
                        </span>
                        <div class="flex gap-1">
                            <x-button
                                color="secondary"
                                light
                                sm
                                icon="chevron-left"
                                :title="__('Previous')"
                                :aria-label="__('Previous')"
                                :disabled="$group['pagination']['current_page'] <= 1"
                                wire:click="setGroupPage('{{ $group['key'] }}', {{ $group['pagination']['current_page'] - 1 }})"
                            />
                            <x-button
                                color="secondary"
                                light
                                sm
                                icon="chevron-right"
                                :title="__('Next')"
                                :aria-label="__('Next')"
                                :disabled="$group['pagination']['current_page'] >= $group['pagination']['last_page']"
                                wire:click="setGroupPage('{{ $group['key'] }}', {{ $group['pagination']['current_page'] + 1 }})"
                            />
                        </div>
                    </div>
                </td>
            </tr>
        @endif
    @endif
@endforeach

{{-- Groups-level pagination --}}
@if (($this->data['groups_pagination']['last_page'] ?? 1) > 1)
    <tr wire:key="groups-pagination">
        <td colspan="{{ $colCount }}" class="border-b border-gray-100 px-3 py-2 dark:border-secondary-700">
            <div class="flex items-center justify-between text-sm text-gray-500 dark:text-gray-400">
                <span>
                    {{ __('Groups') }}: {{ __('Showing') }}
                    {{ $this->data['groups_pagination']['current_page'] ?? 1 }}
                    {{ __('of') }} {{ $this->data['groups_pagination']['last_page'] ?? 1 }}
                </span>
                <div class="flex gap-1">
                    <x-button
                        color="secondary"
                        light
                        sm
                        icon="chevron-left"
                        :title="__('Previous')"
                        :aria-label="__('Previous')"
                        :disabled="($this->data['groups_pagination']['current_page'] ?? 1) <= 1"
                        wire:click="setGroupsPage({{ ($this->data['groups_pagination']['current_page'] ?? 1) - 1 }})"
                    />
                    <x-button
                        color="secondary"
                        light
                        sm
                        icon="chevron-right"
                        :title="__('Next')"
                        :aria-label="__('Next')"
                        :disabled="($this->data['groups_pagination']['current_page'] ?? 1) >= ($this->data['groups_pagination']['last_page'] ?? 1)"
                        wire:click="setGroupsPage({{ ($this->data['groups_pagination']['current_page'] ?? 1) + 1 }})"
                    />
                </div>
            </div>
        </td>
    </tr>
@endif
