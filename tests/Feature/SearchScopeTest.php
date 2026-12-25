<?php

use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Fixtures\Livewire\PagedScoutPostDataTable;
use Tests\Fixtures\Livewire\PostDataTable;

beforeEach(function (): void {
    $this->user = createTestUser();
    $this->actingAs($this->user);
});

function exportedJson(object $response): array
{
    ob_start();
    $response->sendContent();

    return json_decode(ob_get_clean(), true);
}

it('selects only the searched rows when everything is selected', function (): void {
    $alpha = createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Alpha', 'content' => 'first']);
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Beta', 'content' => 'second']);
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Gamma', 'content' => 'third']);

    $component = Livewire::test(PostDataTable::class)
        ->set('search', 'Alpha')
        ->call('loadData')
        ->set('selected', ['*']);

    expect($component->instance()->getDataForTesting()['total'])->toBe(1)
        ->and($component->instance()->getSelectedValues())->toBe([$alpha->getKey()]);
});

describe('search through a search engine', function (): void {
    beforeEach(function (): void {
        config(['scout.driver' => 'collection']);

        // The hits are ordered with FIELD(), which sqlite does not know.
        DB::connection()->getPdo()->sqliteCreateFunction(
            'FIELD',
            fn (mixed $value, mixed ...$list): int => (int) array_search($value, $list) + 1
        );

        $this->hits = [];
        foreach (range(1, 5) as $number) {
            $this->hits[] = createTestPost([
                'user_id' => $this->user->getKey(),
                'title' => 'Hit ' . $number,
                'is_published' => $number % 2 === 0,
            ])->getKey();
        }

        createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Other']);
    });

    it('keeps showing one page of hits in the table', function (): void {
        $component = Livewire::test(PagedScoutPostDataTable::class)
            ->set('search', 'Hit')
            ->call('loadData');

        $data = $component->instance()->getDataForTesting();

        expect($data['total'])->toBe(5)
            ->and($data['data'])->toHaveCount(2);
    });

    it('counts every hit a column filter leaves as selected', function (): void {
        $component = Livewire::test(PagedScoutPostDataTable::class)
            ->set('search', 'Hit')
            ->call('setTextFilter', 'is_published', '0')
            ->set('selected', ['*']);

        expect($component->instance()->getSelectedValues())->toHaveCount(3)
            ->and($component->get('wildcardSelectTotal'))->toBe(3);
    });

    it('quotes the table in the order of the hits', function (): void {
        $builder = (new Tests\Fixtures\Support\PagedScoutBuilder(new Tests\Fixtures\Models\SearchablePost(), 'Hit'))
            ->toEloquentBuilder();

        expect($builder->toSql())->toContain('FIELD("posts"."id", ');
    });

    it('sorts the hits by a column of a relation', function (): void {
        $component = Livewire::test(PagedScoutPostDataTable::class)
            ->set('enabledCols', ['title', 'user.name'])
            ->set('search', 'Hit')
            ->call('sortTable', 'user.name');

        expect($component->get('userOrderBy'))->toBe('user.name')
            ->and(array_column($component->instance()->getDataForTesting()['data'], 'title'))->toBe(['Hit 1', 'Hit 2']);
    });

    it('selects every hit when everything is selected', function (): void {
        $component = Livewire::test(PagedScoutPostDataTable::class)
            ->set('search', 'Hit')
            ->call('loadData')
            ->set('selected', ['*']);

        expect($component->instance()->getSelectedValues())->toEqualCanonicalizing($this->hits);
    });

    it('exports every hit and not only the current page', function (): void {
        $component = Livewire::test(PagedScoutPostDataTable::class)
            ->set('search', 'Hit')
            ->call('loadData');

        $rows = exportedJson($component->instance()->export(['title'], 'json'));

        expect($rows)->toHaveCount(5);
    });

    it('groups every hit and not only the current page', function (): void {
        $component = Livewire::test(PagedScoutPostDataTable::class)
            ->set('search', 'Hit')
            ->call('loadData')
            ->call('setGroupBy', 'is_published');

        $data = $component->instance()->getDataForTesting();

        expect(array_sum(array_column($data['groups'], 'count')))->toBe(5);
    });
});

it('searches only in columns the table can filter on', function (): void {
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Alpha', 'content' => 'first']);
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Beta', 'content' => 'second']);

    $component = Livewire::test(Tests\Fixtures\Livewire\AppendsPostDataTable::class)
        ->set('enabledCols', ['title', 'expensive', 'comments_count'])
        ->call('loadData');

    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    $component->set('search', 'Alpha')->call('loadData');

    $rows = collect($queries)->last(fn (string $sql): bool => str_contains($sql, 'from "posts"') && str_contains($sql, 'limit'));

    expect($rows)->toContain('"title" like ?')
        ->not->toContain('"expensive" like')
        ->not->toContain('"comments_count" like')
        ->and(array_column($component->instance()->getDataForTesting()['data'], 'title'))->toBe(['Alpha']);
});
