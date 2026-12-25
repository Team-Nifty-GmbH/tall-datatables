<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use TeamNiftyGmbH\DataTable\Helpers\SessionFilter;
use Tests\Fixtures\Livewire\PostDataTable;
use Tests\Fixtures\Livewire\PostWithRelationsDataTable;
use Tests\Fixtures\Models\Post;

beforeEach(function (): void {
    $this->user = createTestUser();
    $this->actingAs($this->user);
});

function rowQueryOf(object $component, string $method, mixed ...$arguments): string
{
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    $component->call($method, ...$arguments);

    return collect($queries)
        ->last(fn (string $sql): bool => str_contains($sql, 'from "posts"') && str_contains($sql, 'limit'));
}

it('drops the session filter name once the stored filter is gone', function (): void {
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Match']);
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Other']);

    SessionFilter::make(
        PostDataTable::class,
        function ($query): void {
            $query->where('title', 'Match');
        },
        'only match'
    )->store();

    $component = Livewire::test(PostDataTable::class)->call('loadData');

    expect($component->instance()->getDataForTesting()['total'])->toBe(1)
        ->and($component->get('sessionFilter'))->toBe(['name' => 'only match']);

    Cache::flush();

    $component->call('gotoPage', 1);

    expect($component->instance()->getDataForTesting()['total'])->toBe(2)
        ->and($component->get('sessionFilter'))->toBe([]);
});

it('sorts by a column added as the first sort with shift', function (): void {
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Bravo']);
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Charlie']);
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Alpha']);

    $component = Livewire::test(PostDataTable::class)
        ->call('loadData')
        ->call('sortTable', 'title', true);

    expect(array_column($component->instance()->getDataForTesting()['data'], 'title'))
        ->toBe(['Alpha', 'Bravo', 'Charlie']);
});

it('counts all rows of a grouped table and not only the groups of the current page', function (): void {
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'One', 'is_published' => true]);
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Two', 'is_published' => true]);
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Three', 'is_published' => false]);

    $component = Livewire::test(PostDataTable::class)
        ->set('groupsPerPage', 1)
        ->call('loadData')
        ->call('setGroupBy', 'is_published');

    $data = $component->instance()->getDataForTesting();

    expect($data['groups'])->toHaveCount(1)
        ->and($data['total'])->toBe(3);
});

it('does not count groups that only hold deleted rows', function (): void {
    $other = createTestUser();

    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Kept']);
    createTestPost(['user_id' => $other->getKey(), 'title' => 'Removed'])->delete();

    $component = Livewire::test(PostDataTable::class)
        ->call('loadData')
        ->call('setGroupBy', 'user_id');

    $data = $component->instance()->getDataForTesting();

    expect($data['groups'])->toHaveCount(1)
        ->and($data['groups_pagination']['total'])->toBe(1);
});

describe('stable row order', function (): void {
    beforeEach(function (): void {
        foreach (range(1, 6) as $number) {
            createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Post ' . $number, 'is_published' => true]);
        }
    });

    it('orders rows with equal sort values by their key', function (): void {
        $component = Livewire::test(PostDataTable::class)->call('loadData');

        expect(rowQueryOf($component, 'sortTable', 'is_published'))
            ->toEndWith('order by "is_published" asc, "posts"."id" asc limit 15 offset 0');
    });

    it('orders the key in the direction of the last sort', function (): void {
        $component = Livewire::test(PostDataTable::class)->call('loadData')->call('sortTable', 'created_at');

        expect(rowQueryOf($component, 'sortTable', 'created_at'))
            ->toEndWith('order by "created_at" desc, "posts"."id" desc limit 15 offset 0');
    });

    it('does not repeat the key when it is the sort column already', function (): void {
        $component = Livewire::test(PostDataTable::class)->call('loadData');

        expect(rowQueryOf($component, 'loadData'))->toEndWith('order by "id" desc limit 15 offset 0')
            ->and(rowQueryOf($component, 'sortTable', 'id'))->toEndWith('order by "id" asc limit 15 offset 0');
    });

    it('keeps the key last when sorting by a relation column', function (): void {
        $component = Livewire::test(PostWithRelationsDataTable::class)->call('loadData');

        expect(rowQueryOf($component, 'sortTable', 'user.name'))
            ->toContain('order by "users"."name" asc, "posts"."id" asc');
    });

    it('leaves the order alone when the builder groups its rows', function (): void {
        $component = Livewire::test(Tests\Fixtures\Livewire\GroupedBuilderPostDataTable::class)->call('loadData');

        expect(rowQueryOf($component, 'sortTable', 'is_published'))
            ->toContain('order by "is_published" asc limit');
    });

    it('shows every row exactly once across pages', function (): void {
        $component = Livewire::test(PostDataTable::class)
            ->set('perPage', 2)
            ->call('loadData')
            ->call('sortTable', 'is_published')
            ->call('sortTable', 'is_published');

        $keys = [];
        foreach (range(1, 3) as $page) {
            $component->call('gotoPage', $page);
            $keys = array_merge($keys, array_column($component->instance()->getDataForTesting()['data'], 'id'));
        }

        // all rows share the sort value, so only the key decides, in the direction of the sort
        expect($component->get('userOrderAsc'))->toBeFalse()
            ->and($keys)->toBe(Post::query()->orderByDesc('id')->pluck('id')->all());
    });
});
