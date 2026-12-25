<?php

namespace Tests\Fixtures\Livewire;

use Livewire\Attributes\Layout;
use TeamNiftyGmbH\DataTable\DataTable;
use Tests\Fixtures\Models\UserWithLatestPost;

#[Layout('components.layouts.app')]
class UserWithLatestPostDataTable extends DataTable
{
    public array $enabledCols = [
        'name',
        'latest_post.title',
    ];

    protected string $model = UserWithLatestPost::class;
}
