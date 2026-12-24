<?php

use Livewire\Livewire;
use Tests\Fixtures\Livewire\TimezonePostDataTable;

beforeEach(function (): void {
    $this->user = createTestUser();
    $this->actingAs($this->user);
});

describe('Filter timezone conversion', function (): void {
    it('converts datetime filter value from display timezone to database timezone', function (): void {
        // Post created at 14:30 UTC
        $post = createTestPost([
            'user_id' => $this->user->getKey(),
            'title' => 'Timezone Test',
            'created_at' => '2024-01-15 14:30:00',
        ]);

        // User in Europe/Berlin filters for >= 15:30 Berlin time (= 14:30 UTC)
        $component = Livewire::test(TimezonePostDataTable::class);
        $component->set('userFilters', [
            [['column' => 'created_at', 'operator' => '>=', 'value' => '15.01.2024 15:30']],
        ]);
        $component->call('loadData');

        $data = $component->instance()->getDataForTesting();
        expect($data['total'])->toBe(1);
    });

    it('excludes records outside display timezone range', function (): void {
        // Post created at 13:00 UTC = 14:00 Berlin
        $post = createTestPost([
            'user_id' => $this->user->getKey(),
            'title' => 'Too Early',
            'created_at' => '2024-01-15 13:00:00',
        ]);

        // User in Berlin filters for >= 15:00 Berlin time (= 14:00 UTC)
        // Post at 14:00 Berlin should NOT match >= 15:00 Berlin
        $component = Livewire::test(TimezonePostDataTable::class);
        $component->set('userFilters', [
            [['column' => 'created_at', 'operator' => '>=', 'value' => '15.01.2024 15:00']],
        ]);
        $component->call('loadData');

        $data = $component->instance()->getDataForTesting();
        expect($data['total'])->toBe(0);
    });

    it('converts date-only filter with timezone (date boundary shift)', function (): void {
        // Post created at 23:30 UTC on Jan 15 = 00:30 Berlin on Jan 16
        $post = createTestPost([
            'user_id' => $this->user->getKey(),
            'title' => 'Late Night UTC',
            'created_at' => '2024-01-15 23:30:00',
        ]);

        // User in Berlin filters for Jan 16 — should find the post because 23:30 UTC = Jan 16 in Berlin
        $component = Livewire::test(TimezonePostDataTable::class);
        $component->set('userFilters', [
            [['column' => 'created_at', 'operator' => '>=', 'value' => '16.01.2024']],
        ]);
        $component->call('loadData');

        $data = $component->instance()->getDataForTesting();
        expect($data['total'])->toBe(1);
    });

    it('handles DST correctly in summer', function (): void {
        // Post created at 14:00 UTC on July 15 = 16:00 Berlin (CEST, UTC+2)
        $post = createTestPost([
            'user_id' => $this->user->getKey(),
            'title' => 'Summer Post',
            'created_at' => '2024-07-15 14:00:00',
        ]);

        // User in Berlin filters for >= 16:00 Berlin (= 14:00 UTC in summer)
        $component = Livewire::test(TimezonePostDataTable::class);
        $component->set('userFilters', [
            [['column' => 'created_at', 'operator' => '>=', 'value' => '15.07.2024 16:00']],
        ]);
        $component->call('loadData');

        $data = $component->instance()->getDataForTesting();
        expect($data['total'])->toBe(1);
    });

    it('does not convert when timezones are the same', function (): void {
        $post = createTestPost([
            'user_id' => $this->user->getKey(),
            'title' => 'Same TZ',
            'created_at' => '2024-01-15 14:30:00',
        ]);

        // PostDataTable has same db and display timezone (both config('app.timezone'))
        $component = Livewire::test(Tests\Fixtures\Livewire\PostDataTable::class);
        $component->set('userFilters', [
            [['column' => 'created_at', 'operator' => '>=', 'value' => '15.01.2024 14:30']],
        ]);
        $component->call('loadData');

        $data = $component->instance()->getDataForTesting();
        expect($data['total'])->toBe(1);
    });
});

describe('Date filter without a time', function (): void {
    beforeEach(function (): void {
        createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Day before', 'created_at' => '2024-01-14 23:59:59']);
        createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Noon', 'created_at' => '2024-01-15 12:00:00']);
        createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Day after', 'created_at' => '2024-01-16 00:00:00']);
    });

    it('includes the whole last day of a range', function (): void {
        $component = Livewire::test(Tests\Fixtures\Livewire\PostDataTable::class)
            ->set('userFilters', [
                [['column' => 'created_at', 'operator' => 'between', 'value' => ['01.01.2024', '15.01.2024']]],
            ])
            ->call('loadData');

        expect(collect($component->instance()->getDataForTesting()['data'])->pluck('title')->sort()->values()->all())
            ->toBe(['Day before', 'Noon']);
    });

    it('includes the whole day when filtering up to a day', function (): void {
        $component = Livewire::test(Tests\Fixtures\Livewire\PostDataTable::class)
            ->set('userFilters', [
                [['column' => 'created_at', 'operator' => '<=', 'value' => '2024-01-15']],
            ])
            ->call('loadData');

        expect(collect($component->instance()->getDataForTesting()['data'])->pluck('title')->sort()->values()->all())
            ->toBe(['Day before', 'Noon']);
    });

    it('matches the whole day when filtering for a day', function (): void {
        $component = Livewire::test(Tests\Fixtures\Livewire\PostDataTable::class)
            ->set('userFilters', [
                [['column' => 'created_at', 'operator' => '=', 'value' => '15.01.2024']],
            ])
            ->call('loadData');

        expect(collect($component->instance()->getDataForTesting()['data'])->pluck('title')->all())
            ->toBe(['Noon']);
    });

    it('applies the same to a day typed into the filter row', function (string $input, array $titles): void {
        $component = Livewire::test(Tests\Fixtures\Livewire\PostDataTable::class)
            ->call('loadData')
            ->call('setTextFilter', 'created_at', $input);

        expect(collect($component->instance()->getDataForTesting()['data'])->pluck('title')->sort()->values()->all())
            ->toBe($titles);
    })->with([
        ['<=15.01.2024', ['Day before', 'Noon']],
        ['=15.01.2024', ['Noon']],
        ['>=15.01.2024', ['Day after', 'Noon']],
        ['<15.01.2024', ['Day before']],
    ]);

    it('keeps a given time as it is', function (): void {
        $component = Livewire::test(Tests\Fixtures\Livewire\PostDataTable::class)
            ->set('userFilters', [
                [['column' => 'created_at', 'operator' => '<=', 'value' => '15.01.2024 11:00']],
            ])
            ->call('loadData');

        expect(collect($component->instance()->getDataForTesting()['data'])->pluck('title')->all())
            ->toBe(['Day before']);
    });

    it('ends the day in the display timezone', function (): void {
        // 22:30 UTC is 23:30 in Berlin and still the 15th, 23:30 UTC is already the 16th there
        createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Late evening', 'created_at' => '2024-01-15 22:30:00']);
        createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Past midnight', 'created_at' => '2024-01-15 23:30:00']);

        $component = Livewire::test(TimezonePostDataTable::class)
            ->set('userFilters', [
                [['column' => 'created_at', 'operator' => '<=', 'value' => '15.01.2024']],
            ])
            ->call('loadData');

        expect(collect($component->instance()->getDataForTesting()['data'])->pluck('title')->sort()->values()->all())
            ->toBe(['Day before', 'Late evening', 'Noon']);
    });
});

describe('Whole day filter on a relation column', function (): void {
    beforeEach(function (): void {
        // 23:30 in Berlin on the 14th, 23:30 in Berlin on the 15th, 00:30 in Berlin on the 16th
        foreach ([
            'Day before' => '2024-01-14 22:30:00',
            'Late evening' => '2024-01-15 22:30:00',
            'Past midnight' => '2024-01-15 23:30:00',
        ] as $title => $createdAt) {
            createTestPost([
                'user_id' => createTestUser(['created_at' => $createdAt])->getKey(),
                'title' => $title,
            ]);
        }
    });

    it('covers the day in the display timezone', function (string $operator, array $titles): void {
        $component = Livewire::test(TimezonePostDataTable::class)
            ->set('userFilters', [
                [['column' => 'user.created_at', 'operator' => $operator, 'value' => '15.01.2024']],
            ])
            ->call('loadData');

        expect(collect($component->instance()->getDataForTesting()['data'])->pluck('title')->sort()->values()->all())
            ->toBe($titles);
    })->with([
        ['=', ['Late evening']],
        ['<=', ['Day before', 'Late evening']],
    ]);
});
