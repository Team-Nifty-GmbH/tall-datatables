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

describe('aggregates in one statement', function (): void {
    beforeEach(function (): void {
        $this->other = createTestUser();

        foreach ([[10, $this->user], [20, $this->user], [30, $this->other], [null, $this->other]] as [$price, $owner]) {
            createTestPost(['user_id' => $owner->getKey(), 'title' => 'Priced ' . $price, 'price' => $price]);
        }

        $this->picked = ['sum' => ['price'], 'avg' => ['price'], 'min' => ['price'], 'max' => ['price'], 'count' => ['price']];
    });

    it('reads all footer aggregates with one query', function (): void {
        $component = Livewire::test(PostDataTable::class)
            ->set('aggregatableCols', $this->picked)
            ->call('loadData');

        $queries = postQueriesOf($component, 'loadData');
        $aggregates = (new ReflectionMethod($component->instance(), 'getAggregate'))
            ->invoke($component->instance(), Tests\Fixtures\Models\Post::query());

        expect(aggregateQueries($queries))->toHaveCount(1)
            ->and($aggregates)->toEqual([
                'sum' => ['price' => 60],
                'avg' => ['price' => 20],
                'min' => ['price' => 10],
                'max' => ['price' => 30],
                'count' => ['price' => 3],
            ])
            ->and($aggregates['count']['price'])->toBeInt();
    });

    it('returns the same values as asking for each aggregate', function (): void {
        $instance = Livewire::test(PostDataTable::class)
            ->set('aggregatableCols', $this->picked)
            ->call('loadData')
            ->instance();

        $aggregates = (new ReflectionMethod($instance, 'getAggregate'))
            ->invoke($instance, Tests\Fixtures\Models\Post::query()->where('price', '>', 1000));

        $empty = Tests\Fixtures\Models\Post::query()->where('price', '>', 1000);

        expect($aggregates)->toBe([
            'sum' => ['price' => $empty->sum('posts.price')],
            'avg' => ['price' => $empty->avg('posts.price')],
            'min' => ['price' => $empty->min('posts.price')],
            'max' => ['price' => $empty->max('posts.price')],
            'count' => ['price' => $empty->count('posts.price')],
        ]);
    });

    it('reads the aggregates of all groups with the groups', function (): void {
        $component = Livewire::test(PostDataTable::class)
            ->set('aggregatableCols', $this->picked)
            ->call('loadData');

        $queries = postQueriesOf($component, 'setGroupBy', 'user_id');
        $groups = collect($component->instance()->getDataForTesting()['groups'])->keyBy('value');

        $raw = fn (mixed $value): mixed => is_array($value) ? $value['raw'] : $value;

        // one for the groups and one for the footer
        expect(aggregateQueries($queries))->toHaveCount(2)
            ->and($raw($groups[$this->user->getKey()]['aggregates']['sum']['price']))->toEqual(30)
            ->and($raw($groups[$this->user->getKey()]['aggregates']['avg']['price']))->toEqual(15)
            ->and($raw($groups[$this->user->getKey()]['aggregates']['count']['price']))->toEqual(2)
            ->and($raw($groups[$this->other->getKey()]['aggregates']['sum']['price']))->toEqual(30)
            ->and($raw($groups[$this->other->getKey()]['aggregates']['min']['price']))->toEqual(30)
            ->and($raw($groups[$this->other->getKey()]['aggregates']['max']['price']))->toEqual(30)
            ->and($raw($groups[$this->other->getKey()]['aggregates']['count']['price']))->toEqual(1);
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
