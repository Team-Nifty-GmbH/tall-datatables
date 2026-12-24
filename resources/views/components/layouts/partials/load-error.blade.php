{{-- A failed query is not an empty list: saying "no data" or "all clear" here would tell the user the work is done. --}}
<div class="flex w-full flex-col items-center gap-2 dark:text-gray-50" role="alert">
    <x-icon outline name="exclamation-triangle" class="m-auto h-24 w-24" />
    <div class="text-center font-medium">{{ __('The data could not be loaded.') }}</div>
    @if (is_string($this->data['error'] ?? null))
        <div class="max-w-full text-center text-xs break-words text-gray-500 dark:text-gray-400">{{ $this->data['error'] }}</div>
    @endif
    <x-button color="secondary" light sm icon="arrow-path" loading="loadData" :text="__('Try again')" wire:click="loadData()" />
</div>
