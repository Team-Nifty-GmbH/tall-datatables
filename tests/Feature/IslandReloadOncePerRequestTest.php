<?php

use Livewire\Livewire;
use Tests\Fixtures\Livewire\PostDataTable;

beforeEach(function (): void {
    $this->user = createTestUser();
    $this->actingAs($this->user);
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Reloaded Post']);
});

it('sends each island once when one request reloads the data several times', function (): void {
    $component = Livewire::test(PostDataTable::class)->call('loadData');

    // Livewire bundles calls queued while a slow request is in flight into the next request,
    // so one request can run several reloads: only the last render may reach the browser.
    $component->update(calls: array_fill(0, 3, ['method' => 'reloadData', 'params' => [], 'path' => '']));

    $fragments = collect(data_get($component->effects, 'islandFragments', []));
    $bodies = $fragments->filter(fn (string $fragment): bool => str_contains($fragment, 'name=body'));

    expect($bodies)->toHaveCount(1)
        ->and($bodies->first())->toContain('Reloaded Post')
        ->and($fragments)->toHaveCount(3);
});
