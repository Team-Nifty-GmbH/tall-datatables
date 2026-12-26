<?php

use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Fixtures\Livewire\PagedScoutPostDataTable;
use Tests\Fixtures\Livewire\PostDataTable;
use Tests\Fixtures\Livewire\RestrictedScoutPostDataTable;
use Tests\Fixtures\Models\SearchablePost;
use Tests\Fixtures\Support\PagedScoutBuilder;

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
        $builder = (new PagedScoutBuilder(new SearchablePost(), 'Hit'))
            ->toEloquentBuilder();

        expect($builder->toSql())->toContain('FIELD("posts"."id", ');
    });

    it('sorts the hits by a column of a relation', function (): void {
        $component = Livewire::test(PagedScoutPostDataTable::class)
            ->set('enabledCols', ['title', 'user.name'])
            ->set('search', 'Hit')
            ->call('sortTable', 'user.name');

        expect($component->get('userOrderBy'))->toBe('user.name')
            ->and(data_get($component->instance()->getDataForTesting(), 'data.*.title.raw'))->toBe(['Hit 1', 'Hit 2']);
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

    it('counts only the hits the query of the table leaves', function (): void {
        SearchablePost::query()->whereKey($this->hits[1])->update(['content' => 'visible']);

        $component = Livewire::test(RestrictedScoutPostDataTable::class)
            ->set('search', 'Hit')
            ->call('loadData');

        expect($component->instance()->getDataForTesting()['total'])->toBe(1)
            ->and($component->get('wildcardSelectTotal'))->toBe(1);
    });

    it('counts no hit when the query leaves out the only one', function (): void {
        $component = Livewire::test(RestrictedScoutPostDataTable::class)
            ->set('search', 'Hit 1')
            ->call('loadData');

        expect($component->instance()->getDataForTesting()['total'])->toBe(0);
    });

    it('fills the pages with the hits the query leaves in the order of the engine', function (): void {
        SearchablePost::query()->whereKey(array_slice($this->hits, 2))->update(['content' => 'visible']);

        $component = Livewire::test(RestrictedScoutPostDataTable::class)
            ->set('search', 'Hit')
            ->call('loadData');

        $firstPage = $component->instance()->getDataForTesting();
        $secondPage = $component->call('gotoPage', 2)->instance()->getDataForTesting();

        expect(array_column($firstPage['data'], 'id'))->toBe([$this->hits[2], $this->hits[3]])
            ->and($firstPage['total'])->toBe(3)
            ->and($firstPage['last_page'])->toBe(2)
            ->and(array_column($secondPage['data'], 'id'))->toBe([$this->hits[4]])
            ->and($secondPage['current_page'])->toBe(2);
    });

    it('keeps highlights and relevance of hits from later engine pages', function (): void {
        SearchablePost::query()->whereKey(array_slice($this->hits, 3))->update(['content' => 'visible']);

        $component = Livewire::test(RestrictedScoutPostDataTable::class)
            ->set('search', 'Hit')
            ->call('loadData');

        $rows = $component->instance()->getDataForTesting()['data'];

        expect(array_column($rows, 'title'))->toBe([
            ['raw' => 'Hit 4', 'display' => '<mark>Hit</mark> 4'],
            ['raw' => 'Hit 5', 'display' => '<mark>Hit</mark> 5'],
        ])
            ->and(array_column($rows, '_relevance'))->toBe([97, 96]);
    });

    it('fills the page when a column filter leaves out the first hits', function (): void {
        SearchablePost::query()->whereKey(array_slice($this->hits, 0, 3))->update(['is_published' => false]);
        SearchablePost::query()->whereKey(array_slice($this->hits, 3))->update(['is_published' => true]);

        $component = Livewire::test(PagedScoutPostDataTable::class)
            ->set('search', 'Hit')
            ->call('setTextFilter', 'is_published', '1');

        $data = $component->instance()->getDataForTesting();

        expect(array_column($data['data'], 'id'))->toBe([$this->hits[3], $this->hits[4]])
            ->and($data['total'])->toBe(2);
    });

    it('does not count trashed hits', function (): void {
        SearchablePost::query()->whereKey($this->hits[4])->update(['deleted_at' => now()]);

        $component = Livewire::test(PagedScoutPostDataTable::class)
            ->set('search', 'Hit')
            ->call('loadData');

        expect($component->instance()->getDataForTesting()['total'])->toBe(4);
    });

    it('keeps a row from a later engine page when it is refreshed', function (string $method): void {
        SearchablePost::query()->whereKey($this->hits[4])->update(['content' => 'visible']);

        $component = Livewire::test(RestrictedScoutPostDataTable::class)
            ->set('search', 'Hit')
            ->call('loadData')
            ->instance();
        // the rows are not kept between two requests
        $component->loadData();
        $component->{$method}(['model' => ['id' => $this->hits[4]]]);

        expect(array_column($component->getDataForTesting()['data'], 'id'))->toBe([$this->hits[4]]);
    })->with(['refreshRow', 'echoUpdated']);

    it('leaves the engine alone when a shown row is refreshed', function (string $method): void {
        SearchablePost::query()->whereKey($this->hits)->update(['content' => 'visible']);

        $component = Livewire::test(RestrictedScoutPostDataTable::class)
            ->set('search', 'Hit')
            ->instance();
        $component->loadData();
        PagedScoutBuilder::$requestedLimits = [];

        $component->{$method}(['model' => ['id' => $this->hits[0]]]);
        $rowsAfterUpdate = array_column($component->getDataForTesting()['data'], 'id');

        SearchablePost::query()->whereKey($this->hits[0])->update(['content' => 'hidden']);
        $component->{$method}(['model' => ['id' => $this->hits[0]]]);

        expect(PagedScoutBuilder::$requestedLimits)->toBe([])
            ->and($rowsAfterUpdate)->toBe([$this->hits[0], $this->hits[1]])
            ->and(array_column($component->getDataForTesting()['data'], 'id'))->toBe([$this->hits[1]]);
    })->with(['refreshRow', 'echoUpdated']);

    it('does not add a row that is no hit when it is refreshed', function (): void {
        SearchablePost::query()->update(['content' => 'visible']);

        $component = Livewire::test(RestrictedScoutPostDataTable::class)
            ->set('search', 'Hit')
            ->instance();
        $component->loadData();
        $component->refreshRow(['model' => ['id' => SearchablePost::query()->where('title', 'Other')->value('id')]]);

        expect(array_column($component->getDataForTesting()['data'], 'id'))->toBe([$this->hits[0], $this->hits[1]]);
    });

    it('does not count the neighbours a hybrid search adds for a larger limit', function (): void {
        $component = Livewire::test(PagedScoutPostDataTable::class, ['scoutOptions' => ['hybrid' => []]]);
        PagedScoutBuilder::$requestedLimits = [];
        $component->set('search', 'Hit');

        expect(PagedScoutBuilder::$requestedLimits)->toBe([2, 5])
            ->and($component->instance()->getDataForTesting()['total'])->toBe(5)
            ->and($component->get('wildcardSelectTotal'))->toBe(5)
            ->and($component->set('selected', ['*'])->instance()->getSelectedValues())->toEqualCanonicalizing($this->hits);
    });

    it('keeps the total of a hybrid search on the last page', function (): void {
        $component = Livewire::test(PagedScoutPostDataTable::class, ['scoutOptions' => ['hybrid' => []]])
            ->set('search', 'Hit')
            ->call('gotoPage', 3);

        $data = $component->instance()->getDataForTesting();

        expect($data['total'])->toBe(5)
            ->and(array_column($data['data'], 'id'))->toBe([$this->hits[4]])
            ->and($component->get('wildcardSelectTotal'))->toBe(5);
    });

    it('counts a restricted hybrid search without the neighbours', function (): void {
        SearchablePost::query()->whereKeyNot(array_slice($this->hits, 0, 2))->update(['content' => 'visible']);

        $component = Livewire::test(RestrictedScoutPostDataTable::class, ['scoutOptions' => ['hybrid' => []]])
            ->set('search', 'Hit');
        $firstPage = $component->instance()->getDataForTesting();
        $secondPage = $component->call('gotoPage', 2)->instance()->getDataForTesting();

        expect(array_column($firstPage['data'], 'id'))->toBe([$this->hits[2], $this->hits[3]])
            ->and($firstPage['total'])->toBe(3)
            ->and(array_column($secondPage['data'], 'id'))->toBe([$this->hits[4]])
            ->and($secondPage['total'])->toBe(3)
            ->and($component->get('wildcardSelectTotal'))->toBe(3)
            ->and($component->set('selected', ['*'])->instance()->getSelectedValues())
            ->toEqualCanonicalizing(array_slice($this->hits, 2));
    });

    it('reaches every hit when the engine estimates too few', function (): void {
        SearchablePost::query()->whereKey(array_slice($this->hits, 1))->update(['content' => 'visible']);

        $total = fn (string $table): int => Livewire::test($table, ['scoutOptions' => ['estimate' => 2]])
            ->set('search', 'Hit')
            ->instance()
            ->getDataForTesting()['total'];

        expect($total(PagedScoutPostDataTable::class))->toBe(5)
            ->and($total(RestrictedScoutPostDataTable::class))->toBe(4);
    });

    it('asks the engine once when all hits fit on the page', function (): void {
        $component = Livewire::test(PagedScoutPostDataTable::class)
            ->set('perPage', 15);
        PagedScoutBuilder::$requestedLimits = [];

        $component->set('search', 'Hit');

        expect(PagedScoutBuilder::$requestedLimits)->toBe([15]);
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
