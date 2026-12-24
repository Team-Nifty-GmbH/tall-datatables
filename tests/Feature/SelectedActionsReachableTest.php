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
        ->assertSeeHtml('$wire.wildcardSelectTotal - $wire.wildcardSelectExcluded.length')
        ->assertDontSeeHtml('$wire.data')
        ->assertSee(':count selected');
});

it('keeps the number of matching rows for select all beyond the first page', function (): void {
    foreach (range(1, 20) as $i) {
        createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Row ' . $i]);
    }

    $component = Livewire::test(UnfilterableSelectedActionsPostDataTable::class)
        ->set('perPage', 5)
        ->set('selected', ['*'])
        ->set('wildcardSelectExcluded', [1, 2])
        ->call('loadData');

    // the client subtracts the excluded rows, the snapshot has to carry the total for that
    expect($component->get('wildcardSelectTotal'))->toBe(21)
        ->and(data_get($component->snapshot, 'data.wildcardSelectTotal'))->toBe(21);
});

it('counts every matching row for select all on a grouped table', function (): void {
    foreach (range(1, 6) as $i) {
        createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Row ' . $i, 'is_published' => $i % 2 === 0]);
    }

    $component = Livewire::test(UnfilterableSelectedActionsPostDataTable::class)
        ->set('groupsPerPage', 1)
        ->call('setGroupBy', 'is_published')
        ->set('selected', ['*']);

    // only one of the two groups is on the page, the selection still covers both
    expect($component->get('wildcardSelectTotal'))->toBe(Tests\Fixtures\Models\Post::query()->count())
        ->and($component->get('wildcardSelectTotal'))->toBeGreaterThan(
            array_sum(array_column($component->get('data.groups') ?? [], 'count'))
        );
});
