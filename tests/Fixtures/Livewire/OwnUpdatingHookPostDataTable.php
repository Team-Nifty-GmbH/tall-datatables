<?php

namespace Tests\Fixtures\Livewire;

use TeamNiftyGmbH\DataTable\DataTable;
use Tests\Fixtures\Models\Post;

class OwnUpdatingHookPostDataTable extends DataTable
{
    public array $availableCols = [
        'title',
        'content',
    ];

    public array $enabledCols = [
        'title',
        'content',
    ];

    public bool $isSelectable = false;

    public string $positionsView = 'table';

    protected string $model = Post::class;

    public function updating(string $name, mixed $value): void {}
}
