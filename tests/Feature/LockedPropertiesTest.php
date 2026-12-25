<?php

use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Fixtures\Livewire\FilteredPostDataTable;
use Tests\Fixtures\Livewire\NonExportablePostDataTable;
use Tests\Fixtures\Livewire\OwnUpdatingHookPostDataTable;
use Tests\Fixtures\Livewire\PostDataTable;
use Tests\Fixtures\Livewire\RestrictedColsPostDataTable;
use Tests\Fixtures\Models\User;

beforeEach(function (): void {
    $this->user = createTestUser();
    $this->other = createTestUser();
    $this->actingAs($this->user);

    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'First']);
    createTestPost(['user_id' => $this->other->getKey(), 'title' => 'Second']);
});

afterEach(function (): void {
    FilteredPostDataTable::$testFilters = [];
});

describe('loadFilter', function (): void {
    it('keeps the model of the table', function (): void {
        $component = Livewire::test(PostDataTable::class)
            ->call('loadData')
            ->call('loadFilter', ['model' => User::class, 'modelTable' => 'users', 'enabledCols' => ['title']]);

        expect($component->get('modelTable'))->toBe('posts')
            ->and($component->get('enabledCols'))->toBe(['title'])
            ->and(json_encode($component->instance()->getDataForTesting()))
            ->not->toContain($this->other->email);
    });

    it('keeps the fixed filters of the table', function (): void {
        FilteredPostDataTable::$testFilters = [['user_id', '=', $this->user->getKey()]];

        $component = Livewire::test(FilteredPostDataTable::class)
            ->call('loadData')
            ->call('loadFilter', ['filters' => [], 'perPage' => 25]);

        expect($component->get('filters'))->toBe([['user_id', '=', $this->user->getKey()]])
            ->and($component->get('perPage'))->toBe(25)
            ->and(data_get($component->instance()->getDataForTesting(), 'total'))->toBe(1);
    });

    it('keeps locked properties a subclass declares again', function (): void {
        $component = Livewire::test(RestrictedColsPostDataTable::class)
            ->call('loadFilter', ['availableCols' => ['*'], 'isExportable' => false, 'isSelectable' => true]);

        expect($component->get('availableCols'))->toBe(['title', 'content'])
            ->and($component->get('isExportable'))->toBeTrue()
            ->and($component->get('isSelectable'))->toBeFalse();
    });

    it('skips unknown, static and protected properties', function (): void {
        $component = Livewire::test(PostDataTable::class)
            ->call('loadFilter', [
                'doesNotExist' => 'value',
                'wrapColumnLabels' => true,
                'view' => 'other',
                'model' => User::class,
                'useWireNavigate' => false,
                'userOrderBy' => 'title',
            ]);

        $instance = $component->instance();
        $read = fn (string $property): mixed => (new ReflectionProperty($instance, $property))->getValue($instance);

        expect($component->get('userOrderBy'))->toBe('title')
            ->and($read('view'))->toBe('tall-datatables::livewire.data-table')
            ->and($read('model'))->toBe(Tests\Fixtures\Models\Post::class)
            ->and($read('useWireNavigate'))->toBeTrue()
            ->and(PostDataTable::$wrapColumnLabels)->toBeFalse()
            ->and(array_key_exists('doesNotExist', get_object_vars($instance)))->toBeFalse()
            ->and(array_key_exists('wrapColumnLabels', get_object_vars($instance)))->toBeFalse();
    });

    it('restores public properties of a subclass', function (): void {
        $component = Livewire::test(OwnUpdatingHookPostDataTable::class)
            ->call('loadFilter', ['positionsView' => 'list', 'activeLayout' => 'grid']);

        expect($component->get('positionsView'))->toBe('list')
            ->and($component->get('activeLayout'))->toBe('grid');
    });

    it('ignores settings of a saved filter the stored list does not allow', function (): void {
        FilteredPostDataTable::$testFilters = [['user_id', '=', $this->user->getKey()]];

        $component = Livewire::test(FilteredPostDataTable::class)
            ->call('loadData')
            ->set('savedFilters', [['id' => 999, 'settings' => ['filters' => [], 'userOrderBy' => 'title']]])
            ->set('loadedFilterId', 999)
            ->call('loadSavedFilter');

        expect($component->get('filters'))->toBe([['user_id', '=', $this->user->getKey()]])
            ->and($component->get('userOrderBy'))->toBe('title');
    });
});

describe('property updates', function (): void {
    it('are refused for locked properties a subclass declares again', function (string $class, string $property, mixed $value): void {
        Livewire::test($class)->set($property, $value);
    })->with([
        [RestrictedColsPostDataTable::class, 'availableCols', ['*']],
        [RestrictedColsPostDataTable::class, 'availableCols.0', 'price'],
        [NonExportablePostDataTable::class, 'isExportable', true],
        [PostDataTable::class, 'isSelectable', false],
        [PostDataTable::class, 'isFilterable', false],
        [OwnUpdatingHookPostDataTable::class, 'availableCols', ['*']],
        [OwnUpdatingHookPostDataTable::class, 'isSelectable', true],
    ])->throws(CannotUpdateLockedPropertyException::class);

    it('are still accepted for open properties', function (): void {
        $component = Livewire::test(OwnUpdatingHookPostDataTable::class)
            ->set('positionsView', 'list')
            ->set('userOrderBy', 'title')
            ->set('enabledCols', ['title']);

        expect($component->get('positionsView'))->toBe('list')
            ->and($component->get('userOrderBy'))->toBe('title')
            ->and($component->get('enabledCols'))->toBe(['title']);
    });
});

describe('server side configuration', function (): void {
    it('accepts filters and available columns as mount parameters', function (): void {
        $component = Livewire::test(PostDataTable::class, [
            'filters' => [['user_id', '=', $this->user->getKey()]],
            'availableCols' => ['title'],
        ])->call('loadData');

        expect($component->get('filters'))->toBe([['user_id', '=', $this->user->getKey()]])
            ->and($component->get('availableCols'))->toBe(['title'])
            ->and(data_get($component->instance()->getDataForTesting(), 'total'))->toBe(1);
    });

    it('keeps the values a subclass declares', function (): void {
        $component = Livewire::test(OwnUpdatingHookPostDataTable::class)->call('loadData');

        expect($component->get('availableCols'))->toBe(['title', 'content'])
            ->and($component->get('isSelectable'))->toBeFalse()
            ->and(data_get($component->instance()->getDataForTesting(), 'total'))->toBe(2);
    });
});
