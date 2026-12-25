<?php

use Livewire\Livewire;
use Tests\Fixtures\Livewire\PostDataTable;

beforeEach(function (): void {
    $this->user = createTestUser();
    $this->actingAs($this->user);
});

it('signals the negate state by more than colour', function (): void {
    Livewire::test(PostDataTable::class)
        ->call('loadData')
        ->assertSeeHtml('x-bind:aria-pressed="negated.toString()"')
        ->assertSeeHtml('x-text="negated ? \'≠\' : \'=\'"')
        ->assertSeeHtml('aria-label="' . e(__('Negate filter')) . '"');
});
