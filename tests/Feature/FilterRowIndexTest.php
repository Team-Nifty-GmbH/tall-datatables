<?php

use Livewire\Livewire;
use Tests\Fixtures\Livewire\PostDataTable;

beforeEach(function (): void {
    $this->user = createTestUser();
    $this->actingAs($this->user);

    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Apple', 'content' => 'red']);
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Banana', 'content' => 'yellow']);
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Banana', 'content' => 'green']);
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Lemon', 'content' => 'yellow']);
});

function filterRowTitles(object $component): array
{
    return collect($component->instance()->getDataForTesting()['data'])
        ->map(fn (array $row): string => data_get($row, 'title.raw', $row['title']) . ' ' . data_get($row, 'content.raw', $row['content']))
        ->sort()
        ->values()
        ->all();
}

it('moves the following filter rows up when the last filter of a row is removed', function (): void {
    $component = Livewire::test(PostDataTable::class)
        ->call('loadData')
        ->call('setTextFilter', 'title', 'Apple', 0)
        ->call('setTextFilter', 'title', 'Banana', 1)
        ->call('removeFilter', 0, 0);

    expect($component->get('userFilters'))->toHaveCount(1)
        ->and(array_keys($component->get('textFilters')))->toBe([0]);

    $component->call('setTextFilter', 'content', 'yellow', 0);

    expect($component->get('userFilters'))->toHaveCount(1)
        ->and(filterRowTitles($component))->toBe(['Banana yellow']);
});

it('moves the following filter rows up when a filter row is removed as a whole', function (): void {
    $component = Livewire::test(PostDataTable::class)
        ->call('loadData')
        ->call('setTextFilter', 'title', 'Apple', 0)
        ->call('setTextFilter', 'title', 'Banana', 1)
        ->call('setTextFilter', 'title', 'Lemon', 2)
        ->call('removeFilterGroup', 1);

    expect($component->get('textFilters'))->toBe([
        0 => ['title' => 'Apple'],
        1 => ['title' => 'Lemon'],
    ]);

    $component->call('setTextFilter', 'content', 'yellow', 1);

    expect($component->get('userFilters'))->toHaveCount(2)
        ->and(filterRowTitles($component))->toBe(['Apple red', 'Lemon yellow']);
});
