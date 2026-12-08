<?php

namespace Tests\Fixtures\Livewire;

use TeamNiftyGmbH\DataTable\DataTable;
use Tests\Fixtures\Models\Post;

class AppendsPostDataTable extends DataTable
{
    public array $appends = [
        'expensive',
    ];

    public array $enabledCols = [
        'title',
        'expensive',
    ];

    protected string $model = Post::class;
}
