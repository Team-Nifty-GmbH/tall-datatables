<?php

use Livewire\Livewire;
use Tests\Fixtures\Livewire\ComputedColumnPostDataTable;
use Tests\Fixtures\Livewire\PostDataTable;

beforeEach(function (): void {
    $this->user = createTestUser();
    $this->actingAs($this->user);

    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'With content', 'content' => 'Text']);
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Without content', 'content' => null]);
});

it('ignores a text filter on a computed column', function (): void {
    $component = Livewire::test(ComputedColumnPostDataTable::class)
        ->call('setTextFilter', 'has_content', 'someone@example.com')
        ->assertSet('textFilters', [])
        ->assertSet('userFilters', []);

    $component->call('loadData');

    expect($component->instance()->getDataForTesting()['total'])->toBe(2);
});

it('drops only the computed column from filters stored earlier', function (): void {
    $component = Livewire::test(ComputedColumnPostDataTable::class)
        ->set('userFilters', [[
            ['column' => 'has_content', 'operator' => 'like', 'value' => '%someone@example.com%', 'source' => 'text'],
            ['column' => 'title', 'operator' => 'like', 'value' => '%Without%', 'source' => 'text'],
        ]]);

    $component->call('loadData');

    expect($component->instance()->getDataForTesting()['total'])->toBe(1)
        ->and(data_get($component->get('userFilters'), '*.*.column'))->toBe(['title']);
});

it('names the computed columns as not filterable', function (): void {
    Livewire::test(ComputedColumnPostDataTable::class)
        ->call('loadData')
        ->assertSet('unfilterableCols', ['has_content']);

    Livewire::test(PostDataTable::class)
        ->call('loadData')
        ->assertSet('unfilterableCols', []);
});

it('still filters by a relation count and a relation column', function (string $column, string $value, int $total): void {
    $component = Livewire::test(ComputedColumnPostDataTable::class)
        ->call('setTextFilter', $column, $value);

    $component->call('loadData');

    expect($component->instance()->getDataForTesting()['total'])->toBe($total);
})->with([
    'count' => ['comments_count', '>0', 0],
    'relation' => ['user.name', 'nobody', 0],
]);
