<?php

use Livewire\Livewire;
use Tests\Fixtures\Livewire\GridPostDataTable;
use Tests\Fixtures\Livewire\PostDataTable;
use Tests\Fixtures\Models\Post;

beforeEach(function (): void {
    $this->user = createTestUser();
    $this->actingAs($this->user);
});

function footerHtml($component): string
{
    // after a property was set the table answers with its islands, not with a full render
    return $component->html() . implode('', data_get($component->effects, 'islandFragments', []));
}

function insertPosts(int $count, int $userId): void
{
    collect(range(1, $count))
        ->map(fn (int $i): array => ['user_id' => $userId, 'title' => 'Post ' . $i, 'content' => 'Content', 'is_published' => true])
        ->chunk(200)
        ->each(fn ($chunk) => Post::query()->insert($chunk->all()));
}

it('offers to load more only while rows are left', function (string $table): void {
    insertPosts(20, $this->user->getKey());

    $html = footerHtml(Livewire::test($table)->set('hasInfiniteScroll', true)->call('loadData'));

    expect($html)->not->toContain(__('Loading...'))
        ->toContain(__('Load more'))
        ->toContain('wire:click="loadMore()"');
})->with([[PostDataTable::class], [GridPostDataTable::class]]);

it('shows no load more button once every row is loaded', function (string $table): void {
    insertPosts(3, $this->user->getKey());

    $html = footerHtml(Livewire::test($table)->set('hasInfiniteScroll', true)->call('loadData'));

    expect($html)->not->toContain(__('Loading...'))
        ->not->toContain(__('Load more'));
})->with([[PostDataTable::class], [GridPostDataTable::class]]);

it('says so when the row cap of infinite scroll is reached', function (): void {
    insertPosts(1001, $this->user->getKey());

    $html = footerHtml(Livewire::test(PostDataTable::class)->set('hasInfiniteScroll', true)->set('perPage', 1000)->call('loadData'));

    expect($html)->not->toContain(__('Load more'))
        ->toContain(__('Showing the first :count of :total rows. Narrow the search or the filters to see the rest.', ['count' => 1000, 'total' => 1001]));
});

it('leaves the footer to the group pagination on a grouped table', function (string $table): void {
    insertPosts(1001, $this->user->getKey());

    $component = Livewire::test($table)->set('hasInfiniteScroll', true)->set('perPage', 1000)->call('setGroupBy', 'is_published');

    expect(footerHtml($component))->not->toContain(__('Load more'))
        ->not->toContain('Narrow the search or the filters');

    expect(footerHtml($component->set('perPage', 15)->call('loadData')))->not->toContain(__('Load more'));
})->with([[PostDataTable::class], [GridPostDataTable::class]]);

it('lists the active page size in the per page select', function (): void {
    insertPosts(30, $this->user->getKey());

    expect(footerHtml(Livewire::test(PostDataTable::class)->set('perPage', 20)->call('loadData')))
        ->toContain('<option value="20">20 ' . e(__('per page')) . '</option>');
});
