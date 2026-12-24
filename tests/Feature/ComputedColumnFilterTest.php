<?php

use Livewire\Livewire;
use TeamNiftyGmbH\DataTable\Support\SavedFilterQuery;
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

it('says so when it drops a stored filter on a computed column', function (): void {
    $component = Livewire::test(ComputedColumnPostDataTable::class)
        ->call('loadFilter', [
            'textFilters' => [['has_content' => 'someone@example.com', 'title' => 'Without']],
            'userFilters' => [[
                ['column' => 'has_content', 'operator' => 'like', 'value' => '%someone@example.com%', 'source' => 'text'],
                ['column' => 'title', 'operator' => 'like', 'value' => '%Without%', 'source' => 'text'],
            ]],
        ])
        ->assertDispatched(
            'ts-ui:toast',
            fn (string $event, array $params): bool => str_contains(json_encode($params), 'Has Content')
        )
        ->assertSet('textFilters', [['title' => 'Without']]);

    expect(data_get($component->get('userFilters'), '*.*.column'))->toBe(['title']);

    // told once, the next request has nothing left to drop
    $component->call('loadData')->assertNotDispatched('ts-ui:toast');

    expect($component->instance()->getDataForTesting()['total'])->toBe(1);
});

it('refuses a saved filter with a computed column outside of a screen', function (): void {
    // Dropping one condition would widen the result, for a mailing list by people nobody picked.
    expect(fn () => app(SavedFilterQuery::class)->resolve(ComputedColumnPostDataTable::class, ['userFilters' => [[
        ['column' => 'title', 'operator' => 'like', 'value' => '%content%'],
        ['column' => 'has_content', 'operator' => '=', 'value' => 1],
    ]]]))->toThrow(InvalidArgumentException::class);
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

it('drops a computed column from every stored filter shape', function (array $userFilters): void {
    $component = Livewire::test(ComputedColumnPostDataTable::class)
        ->call('loadFilter', ['userFilters' => $userFilters])
        ->assertDispatched('ts-ui:toast');

    $component->call('loadData');

    expect($component->instance()->getDataForTesting()['total'])->toBe(2)
        ->and(fn () => app(SavedFilterQuery::class)->resolve(ComputedColumnPostDataTable::class, ['userFilters' => $userFilters]))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'text filters of the old format' => [['text' => ['has_content' => 'someone@example.com']]],
    'column as key' => [[['has_content' => 'someone@example.com']]],
]);

it('reads a value list column of the old filter format as an exact value', function (): void {
    // On the first load the value lists are only known once the columns are resolved.
    $component = Livewire::test(PostDataTable::class);
    $table = new class() extends PostDataTable
    {
        public function filtersAfterFirstSearch(array $userFilters): array
        {
            $this->userFilters = $userFilters;
            $this->buildSearch();

            return $this->userFilters;
        }
    };
    $table->enabledCols = $component->get('enabledCols');

    expect($table->filtersAfterFirstSearch(['text' => ['is_published' => '!1']]))
        ->toHaveCount(1)
        ->and(data_get($table->userFilters, '0.0.operator'))->toBe('!=')
        ->and(data_get($table->userFilters, '0.0.value'))->toEqual(1);
});

it('keeps text and user filters on the same row when a whole row is dropped', function (): void {
    $component = Livewire::test(ComputedColumnPostDataTable::class)
        ->call('loadFilter', [
            'textFilters' => [['has_content' => 'x'], ['title' => 'Without']],
            'userFilters' => [
                [['column' => 'has_content', 'operator' => 'like', 'value' => '%x%', 'source' => 'text']],
                [['column' => 'title', 'operator' => 'like', 'value' => '%Without%', 'source' => 'text']],
            ],
        ])
        ->assertSet('textFilters', [['title' => 'Without']])
        ->call('removeFilterGroup', 0)
        ->assertSet('textFilters', []);

    expect($component->get('userFilters'))->toBe([]);
});
