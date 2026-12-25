<?php

use Livewire\Livewire;
use Tests\Fixtures\Livewire\GridPostDataTable;
use Tests\Fixtures\Livewire\PostDataTable;

beforeEach(function (): void {
    $this->user = createTestUser();
    $this->actingAs($this->user);
});

it('lets the sort trigger be reached and used with the keyboard', function (): void {
    Livewire::test(PostDataTable::class)
        ->call('loadData')
        ->assertSeeHtml('x-bind:aria-sort=')
        ->assertSeeHtml('x-bind:role=')
        ->assertSeeHtml('x-bind:tabindex=')
        ->assertSeeHtml('x-on:keydown.enter.prevent=')
        ->assertSeeHtml('x-on:keydown.space.prevent=');
});

it('names the icon only buttons of the table', function (string $label): void {
    Livewire::test(PostDataTable::class)
        ->call('loadData')
        ->assertSeeHtml('aria-label="' . e(__($label)) . '"');
})->with([
    'Table settings',
    'Pin column',
    'Remove AND condition',
    'Remove OR filter row',
    'Add AND condition',
    'Add OR filter row',
]);

it('names the filter inputs after their column', function (): void {
    $html = Livewire::test(PostDataTable::class)->call('loadData')->html();

    expect(substr_count($html, 'x-bind:aria-label="($wire.colLabels || {})[col] || col"'))->toBe(2);
});

it('names the remove buttons of the badges', function (): void {
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Alpha']);

    $component = Livewire::test(PostDataTable::class)
        ->call('loadData')
        ->set('search', 'Alpha')
        ->call('sortTable', 'title');

    expect(implode('', data_get($component->effects, 'islandFragments', [])))
        ->toContain('aria-label="' . e(__('Clear search')) . '"')
        ->toContain('aria-label="' . e(__('Remove sorting')) . '"');
});

it('names the pagination arrows', function (): void {
    foreach (range(1, 20) as $i) {
        createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Post ' . $i]);
    }

    Livewire::test(PostDataTable::class)
        ->call('loadData')
        ->assertSeeHtml('aria-label="' . e(__('Page navigation')) . '"')
        ->assertSeeHtml('aria-label="' . e(__('Previous')) . '"')
        ->assertSeeHtml('aria-label="' . e(__('Next')) . '"');
});

it('names the settings button of the grid', function (): void {
    Livewire::test(GridPostDataTable::class)
        ->call('loadData')
        ->assertSeeHtml('aria-label="' . e(__('Table settings')) . '"');
});

it('makes the group header a button that says whether it is open', function (): void {
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Alpha', 'is_published' => true]);

    $component = Livewire::test(PostDataTable::class)
        ->call('loadData')
        ->call('setGroupBy', 'is_published');

    expect(implode('', data_get($component->effects, 'islandFragments', [])))
        ->toContain('aria-expanded="false"');
});
