<?php

use Livewire\Livewire;
use Tests\Fixtures\Livewire\GridPostDataTable;
use Tests\Fixtures\Livewire\PostDataTable;

beforeEach(function (): void {
    $this->user = createTestUser();
    $this->actingAs($this->user);
    foreach (range(1, 20) as $i) {
        createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Post ' . $i]);
    }
});

it('does not hide the grid card checkbox behind hover alone', function (): void {
    $html = Livewire::test(GridPostDataTable::class)->call('loadData')->html();

    expect($html)->not->toContain('x-show="hover"')
        ->and($html)->toContain('[@media(pointer:coarse)]:opacity-100')
        ->and($html)->toContain('focus-within:opacity-100');
});

it('shows the pin column button on touch devices', function (): void {
    Livewire::test(PostDataTable::class)
        ->call('loadData')
        ->assertSeeHtml('group-hover:opacity-100 focus-visible:opacity-100 [@media(pointer:coarse)]:opacity-100 transition-opacity');
});

it('shows the current page and the total in the mobile pagination', function (): void {
    Livewire::test(PostDataTable::class)
        ->call('loadData')
        ->assertSee(__('Page :page of :pages', ['page' => 1, 'pages' => 2]));
});
