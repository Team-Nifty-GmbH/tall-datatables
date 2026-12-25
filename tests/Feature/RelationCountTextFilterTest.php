<?php

use Livewire\Livewire;
use Tests\Fixtures\Livewire\PostDataTable;

beforeEach(function (): void {
    $this->user = createTestUser();
    $this->actingAs($this->user);

    $three = createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Three']);
    foreach (range(1, 3) as $number) {
        createTestComment(['user_id' => $this->user->getKey(), 'post_id' => $three->getKey()]);
    }

    $one = createTestPost(['user_id' => $this->user->getKey(), 'title' => 'One']);
    createTestComment(['user_id' => $this->user->getKey(), 'post_id' => $one->getKey()]);

    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'None']);
});

function titlesForCountFilter(string $value): array
{
    $component = Livewire::test(PostDataTable::class)
        ->set('enabledCols', ['title', 'comments_count'])
        ->call('loadData')
        ->call('setTextFilter', 'comments_count', $value);

    return collect($component->instance()->getDataForTesting()['data'])->pluck('title')->sort()->values()->all();
}

it('matches the typed number in the filter of a count column', function (): void {
    expect(titlesForCountFilter('3'))->toBe(['Three']);
});

it('finds rows without related records by typing zero', function (): void {
    expect(titlesForCountFilter('0'))->toBe(['None']);
});

it('keeps comparing a count column with an operator', function (string $value, array $titles): void {
    expect(titlesForCountFilter($value))->toBe($titles);
})->with([
    ['=3', ['Three']],
    ['>=1', ['One', 'Three']],
    ['<3', ['None', 'One']],
    ['!=1', ['None', 'Three']],
]);
