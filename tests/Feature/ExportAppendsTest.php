<?php

use Livewire\Livewire;
use Tests\Fixtures\Livewire\AppendsPostDataTable;

beforeEach(function (): void {
    $this->user = createTestUser();
    $this->actingAs($this->user);
});

it('exports the accessor columns the table appends', function (): void {
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Appended', 'content' => 'Shown in the table']);

    $response = Livewire::test(AppendsPostDataTable::class)
        ->instance()
        ->export(['title', 'expensive'], 'csv');

    ob_start();
    $response->sendContent();
    $output = ob_get_clean();

    // The table shows the appended accessor, so the export has to carry it too
    // instead of an empty column.
    expect($output)->toContain(';expensive');
});
