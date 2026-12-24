<?php

use Carbon\Carbon;
use Livewire\Livewire;
use Tests\Fixtures\Livewire\PostDataTable;

beforeEach(function (): void {
    $this->user = createTestUser();
    $this->actingAs($this->user);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function titlesBetween(array $from, array $to): array
{
    $component = Livewire::test(PostDataTable::class)
        ->set('enabledCols', ['title', 'created_at'])
        ->set('userFilters', [[
            ['column' => 'created_at', 'operator' => '>=', 'value' => [['calculation' => $from]]],
            ['column' => 'created_at', 'operator' => '<=', 'value' => [['calculation' => $to]]],
        ]])
        ->call('loadData');

    return collect($component->instance()->getDataForTesting()['data'])->pluck('title')->all();
}

it('resolves last month on the last day of a longer month', function (): void {
    Carbon::setTestNow(Carbon::create(2026, 12, 31, 10));

    createTestPost(['title' => 'November', 'created_at' => '2026-11-15 12:00:00']);
    createTestPost(['title' => 'December', 'created_at' => '2026-12-15 12:00:00']);

    expect(titlesBetween(
        ['operator' => '-', 'value' => 1, 'unit' => 'months', 'is_start_of' => '1', 'start_of' => 'month'],
        ['operator' => '-', 'value' => 1, 'unit' => 'months', 'is_start_of' => '0', 'start_of' => 'month'],
    ))->toBe(['November']);
});

it('resolves last quarter on the last day of a quarter', function (): void {
    Carbon::setTestNow(Carbon::create(2026, 12, 31, 10));

    createTestPost(['title' => 'Third quarter', 'created_at' => '2026-08-15 12:00:00']);
    createTestPost(['title' => 'Fourth quarter', 'created_at' => '2026-11-15 12:00:00']);

    expect(titlesBetween(
        ['operator' => '-', 'value' => 3, 'unit' => 'months', 'is_start_of' => '1', 'start_of' => 'quarter'],
        ['operator' => '-', 'value' => 0, 'unit' => 'months', 'is_start_of' => '1', 'start_of' => 'quarter'],
    ))->toBe(['Third quarter']);
});

it('resolves last year on a leap day', function (): void {
    Carbon::setTestNow(Carbon::create(2028, 2, 29, 10));

    createTestPost(['title' => 'February last year', 'created_at' => '2027-02-10 12:00:00']);
    createTestPost(['title' => 'March last year', 'created_at' => '2027-03-10 12:00:00']);

    expect(titlesBetween(
        ['operator' => '-', 'value' => 1, 'unit' => 'years', 'is_start_of' => '1', 'start_of' => 'month'],
        ['operator' => '-', 'value' => 1, 'unit' => 'years', 'is_start_of' => '0', 'start_of' => 'month'],
    ))->toBe(['February last year']);
});

it('keeps counting days and weeks as before', function (): void {
    Carbon::setTestNow(Carbon::create(2026, 12, 31, 10));

    createTestPost(['title' => 'Yesterday', 'created_at' => '2026-12-30 12:00:00']);
    createTestPost(['title' => 'Last week', 'created_at' => '2026-12-22 12:00:00']);

    expect(titlesBetween(
        ['operator' => '-', 'value' => 1, 'unit' => 'days', 'is_start_of' => '1', 'start_of' => 'day'],
        ['operator' => '-', 'value' => 1, 'unit' => 'days', 'is_start_of' => '0', 'start_of' => 'day'],
    ))->toBe(['Yesterday']);
});
