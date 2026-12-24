<?php

use Livewire\Livewire;
use Tests\Fixtures\Livewire\GridPostDataTable;
use Tests\Fixtures\Livewire\PostDataTable;

beforeEach(function (): void {
    $this->user = createTestUser();
    $this->actingAs($this->user);
    $this->post = createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Alpha', 'is_published' => true]);
});

it('reflects select all on grid cards', function (): void {
    Livewire::test(GridPostDataTable::class)
        ->call('loadData')
        ->assertSeeHtml('$wire.toggleSelected(' . $this->post->getKey() . ')')
        ->assertSeeHtml('!$wire.wildcardSelectExcluded.includes(' . $this->post->getKey() . ')')
        ->assertDontSeeHtml('wire:model.number="selected"');
});

it('reflects select all on grouped rows', function (): void {
    $component = Livewire::test(PostDataTable::class)
        ->call('loadData')
        ->call('setGroupBy', 'is_published');
    $component->call('toggleGroup', '__true__');

    expect(implode('', data_get($component->effects, 'islandFragments', [])))
        ->toContain('$wire.toggleSelected(' . $this->post->getKey() . ')')
        ->toContain('!$wire.wildcardSelectExcluded.includes(' . $this->post->getKey() . ')')
        ->not->toContain('wire:model.number="selected"');
});

it('excludes a row ticked after select all instead of adding it next to the wildcard', function (): void {
    Livewire::test(PostDataTable::class)
        ->call('loadData')
        ->set('selected', ['*'])
        ->call('toggleSelected', $this->post->getKey())
        ->assertSet('selected', ['*'])
        ->assertSet('wildcardSelectExcluded', [$this->post->getKey()]);
});
