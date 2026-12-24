<?php

use Livewire\Livewire;
use Tests\Fixtures\Livewire\GridSelectedActionsPostDataTable;
use Tests\Fixtures\Livewire\ManySelectedActionsPostDataTable;
use Tests\Fixtures\Livewire\UnfilterableSelectedActionsPostDataTable;

beforeEach(function (): void {
    $this->user = createTestUser();
    $this->actingAs($this->user);
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Selectable Row']);
});

it('renders the selected actions once in the filter row', function (): void {
    $html = Livewire::test(ManySelectedActionsPostDataTable::class)->call('loadData')->html();

    expect(substr_count($html, 'x-ref="selectedActionsButton"'))->toBe(1)
        ->and($html)->toContain('Action 1');
});

it('renders the selected actions when the table is not filterable', function (): void {
    Livewire::test(UnfilterableSelectedActionsPostDataTable::class)
        ->call('loadData')
        ->assertSeeHtml('$wire.toggleSelected(')
        ->assertSee('Action 1');
});

it('renders the selected actions in the grid layout', function (): void {
    Livewire::test(GridSelectedActionsPostDataTable::class)
        ->call('loadData')
        ->assertSee('Action 1');
});

it('names the number of selected rows next to the selected actions', function (): void {
    Livewire::test(UnfilterableSelectedActionsPostDataTable::class)
        ->call('loadData')
        ->assertSeeHtml('$wire.wildcardSelectExcluded.length')
        ->assertSee(':count selected');
});
