<?php

use Livewire\Livewire;
use Tests\Fixtures\Livewire\StatusPostDataTable;

beforeEach(function (): void {
    $this->user = createTestUser();
    $this->actingAs($this->user);

    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'draft']);
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'done']);
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'done']);
});

it('labels the filter values of an enum column like its cells', function (): void {
    $component = Livewire::test(StatusPostDataTable::class)->call('loadData');

    $data = $component->instance()->getDataForTesting();

    expect(collect($data['data'])->pluck('title.display')->unique()->values()->all())
        ->toEqualCanonicalizing(['Rough sketch', 'Finished work'])
        ->and($component->get('filterValueLists.title'))->toBe([
            ['value' => 'done', 'label' => 'Finished work'],
            ['value' => 'draft', 'label' => 'Rough sketch'],
        ]);
});

it('groups by a column with an enum cast', function (): void {
    $component = Livewire::test(StatusPostDataTable::class)
        ->call('loadData')
        ->call('setGroupBy', 'title')
        ->assertOk();

    $groups = $component->instance()->getDataForTesting()['groups'];

    expect(array_column($groups, 'count', 'key'))->toBe(['done' => 2, 'draft' => 1])
        ->and(array_column($groups, 'value'))->toBe(['done', 'draft'])
        ->and($groups[0]['label'])->toEndWith(': Finished work');
});

it('opens a group of a column with an enum cast', function (): void {
    $component = Livewire::test(StatusPostDataTable::class)
        ->call('loadData')
        ->call('setGroupBy', 'title')
        ->call('toggleGroup', 'done');

    $groups = $component->instance()->getDataForTesting()['groups'];

    expect($groups[0]['data'])->toHaveCount(2);
});
