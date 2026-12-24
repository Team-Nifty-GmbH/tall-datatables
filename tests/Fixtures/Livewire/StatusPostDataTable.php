<?php

namespace Tests\Fixtures\Livewire;

use Livewire\Attributes\Layout;
use TeamNiftyGmbH\DataTable\DataTable;
use Tests\Fixtures\Models\StatusPost;

#[Layout('components.layouts.app')]
class StatusPostDataTable extends DataTable
{
    public array $enabledCols = [
        'title',
        'content',
    ];

    public bool $isFilterable = true;

    protected string $model = StatusPost::class;
}
