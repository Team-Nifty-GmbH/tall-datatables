<?php

use Livewire\Livewire;
use Tests\Fixtures\Livewire\PostDataTable;
use Tests\Fixtures\Livewire\UserWithLatestPostDataTable;

beforeEach(function (): void {
    $this->user = createTestUser(['name' => 'Avery']);
    $this->actingAs($this->user);
});

it('keeps rows without the relation when sorting by a relation column', function (): void {
    $parent = createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Parent']);
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Child', 'parent_id' => $parent->getKey()]);
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Single']);

    $component = Livewire::test(PostDataTable::class)
        ->set('enabledCols', ['title', 'parent.title'])
        ->call('loadData');

    expect($component->instance()->getDataForTesting()['total'])->toBe(3);

    $component->call('sortTable', 'parent.title');

    $data = $component->instance()->getDataForTesting();

    expect($data['total'])->toBe(3)
        ->and(array_column($data['data'], 'title'))->toEqualCanonicalizing(['Parent', 'Child', 'Single']);
});

it('offers a belongs to column for sorting', function (): void {
    $component = Livewire::test(PostDataTable::class)
        ->set('enabledCols', ['title', 'parent.title', 'user.name'])
        ->call('loadData');

    expect($component->get('sortable'))->toContain('parent.title', 'user.name');
});

it('does not offer the column of a has one relation for sorting', function (): void {
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Latest']);

    $component = Livewire::test(UserWithLatestPostDataTable::class)
        ->call('loadData');

    expect($component->get('sortable'))->toContain('name')
        ->not->toContain('latest_post.title');

    $component->call('sortTable', 'latest_post.title');

    expect($component->instance()->getDataForTesting()['data'])->toHaveCount(1)
        ->and($component->get('userOrderBy'))->toBe('');
});
