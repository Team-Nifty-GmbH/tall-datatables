<?php

use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Fixtures\Livewire\KanbanPostDataTable;
use Tests\Fixtures\Livewire\PostDataTable;

beforeEach(function (): void {
    $this->user = createTestUser();
    $this->actingAs($this->user);
});

function postQueriesOf(object $component, string $method, mixed ...$arguments): array
{
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        if (str_contains($query->sql, 'from "posts"')) {
            $queries[] = $query->sql;
        }
    });

    $component->call($method, ...$arguments);

    return $queries;
}

function aggregateQueries(array $queries): array
{
    return array_values(array_filter(
        $queries,
        fn (string $sql): bool => (bool) preg_match('/\b(sum|avg|min|max)\(/i', $sql)
    ));
}

describe('page sizes', function (): void {
    beforeEach(function (): void {
        config(['tall-datatables.max_per_page' => 3]);

        foreach (range(1, 5) as $number) {
            createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Post ' . $number, 'is_published' => true]);
        }
    });

    it('caps the rows of a page', function (): void {
        $component = Livewire::test(PostDataTable::class)
            ->call('loadData')
            ->call('setPerPage', 1000000);

        expect($component->get('perPage'))->toBe(3)
            ->and($component->instance()->getDataForTesting()['data'])->toHaveCount(3)
            ->and($component->instance()->getDataForTesting()['total'])->toBe(5);
    });

    it('caps the rows of an opened group and the groups of a page', function (): void {
        $component = Livewire::test(PostDataTable::class)
            ->call('loadData')
            ->set('groupPerPage', 1000000)
            ->set('groupsPerPage', 1000000)
            ->call('setGroupBy', 'is_published');

        $component->call('toggleGroup', $component->instance()->getDataForTesting()['groups'][0]['key']);

        $data = $component->instance()->getDataForTesting();

        expect($component->get('groupPerPage'))->toBe(3)
            ->and($component->get('groupsPerPage'))->toBe(3)
            ->and($data['groups'][0]['data'])->toHaveCount(3)
            ->and($data['groups'][0]['count'])->toBe(5);
    });

    it('caps the cards loaded into a lane', function (): void {
        $component = Livewire::test(KanbanPostDataTable::class)
            ->set('kanbanLaneMeta', ['1' => ['loaded' => 1000000]])
            ->call('setLayout', 'kanban');

        expect($component->get('kanbanLaneMeta.1.loaded'))->toBe(3)
            ->and($component->get('kanbanLaneMeta.1.total'))->toBe(5)
            ->and($component->get('kanbanLaneMeta.1.has_more'))->toBeTrue();
    });

});

it('allows a thousand rows on a page by default', function (): void {
    expect(config('tall-datatables.max_per_page'))->toBe(1000);
});

describe('aggregates', function (): void {
    beforeEach(function (): void {
        foreach ([10, 20, 30] as $price) {
            createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Priced ' . $price, 'price' => $price]);
        }
    });

    it('does not compute aggregates that a search does not show', function (): void {
        $component = Livewire::test(PostDataTable::class)
            ->set('aggregatableCols', ['sum' => ['price'], 'avg' => ['price'], 'min' => ['price'], 'max' => ['price']])
            ->call('loadData');

        expect($component->instance()->getDataForTesting()['aggregates'])->not->toBeEmpty();

        $component->set('search', 'Priced');

        $queries = postQueriesOf($component, 'loadData');

        expect(aggregateQueries($queries))->toBe([])
            ->and($component->instance()->getDataForTesting()['aggregates'] ?? [])->toBe([])
            ->and($component->instance()->getDataForTesting()['total'])->toBe(3);
    });
});

describe('kanban', function (): void {
    it('counts all lanes with one query', function (): void {
        foreach (range(1, 4) as $number) {
            createTestPost(['user_id' => $this->user->getKey(), 'is_published' => true]);
        }

        createTestPost(['user_id' => $this->user->getKey(), 'is_published' => false]);

        $component = Livewire::test(KanbanPostDataTable::class);

        $queries = postQueriesOf($component, 'setLayout', 'kanban');

        // one row query per lane and one query for all totals
        expect($queries)->toHaveCount(3)
            ->and($component->get('kanbanLaneMeta'))->toBe([
                '1' => ['loaded' => 4, 'total' => 4, 'has_more' => false],
                '0' => ['loaded' => 1, 'total' => 1, 'has_more' => false],
            ]);
    });
});
