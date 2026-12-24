<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;
use Tests\Fixtures\Livewire\BrokenQueryPostDataTable;

beforeEach(function (): void {
    $this->user = createTestUser();
    $this->actingAs($this->user);
});

it('does not show the empty state when the query fails', function (): void {
    config(['app.debug' => false]);

    Livewire::test(BrokenQueryPostDataTable::class)
        ->call('loadData')
        ->assertDontSee(__('All clear!'))
        ->assertDontSee(__('No data found'))
        ->assertSee(__('The data could not be loaded.'))
        ->assertSeeHtml('wire:click="loadData()"')
        ->assertDontSee('column_that_is_not_there');
});

it('keeps the query and the connection out of the toast', function (): void {
    config(['app.debug' => false]);

    Livewire::test(BrokenQueryPostDataTable::class)
        ->call('loadData')
        ->assertDispatched(
            'ts-ui:toast',
            fn (string $event, array $params): bool => ! str_contains(json_encode($params), 'column_that_is_not_there')
                && ! str_contains(json_encode($params), 'Connection')
        );
});

it('reports the exception', function (): void {
    Exceptions::fake();

    Livewire::test(BrokenQueryPostDataTable::class)->call('loadData');

    Exceptions::assertReported(QueryException::class);
});

it('shows the escaped detail in debug mode only', function (): void {
    config(['app.debug' => true]);

    Livewire::test(BrokenQueryPostDataTable::class)
        ->call('loadData')
        ->assertSee(__('The data could not be loaded.'))
        ->assertSee('column_that_is_not_there');
});
