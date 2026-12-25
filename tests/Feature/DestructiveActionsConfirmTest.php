<?php

use Livewire\Livewire;
use Tests\Fixtures\Livewire\PostDataTable;

beforeEach(function (): void {
    $this->user = createTestUser();
    $this->actingAs($this->user);
});

it('asks before deleting a saved filter, a stored column layout or the layout', function (): void {
    $html = Livewire::test(PostDataTable::class)->call('showSidebar')->html();

    expect($html)
        ->not->toContain('x-on:click="wire.deleteSavedFilter(filter.id)"')
        ->not->toContain('wire:click="$parent.deleteSavedFilterEnabledCols(filter.id)"')
        ->not->toContain('x-on:click="resetLayout()"')
        ->toContain('() => wire.deleteSavedFilter(filter.id))')
        ->toContain('() => $wire.deleteSavedFilterEnabledCols(filter.id))')
        ->toContain('() => resetLayout())')
        ->toContain(e(__('The saved filter will be deleted. This cannot be undone.')))
        ->toContain(e(__('The column layout stored with this filter will be deleted.')))
        ->toContain(e(__('Columns, order, widths and filters of this table are reset to the default.')));
});
