<?php

namespace Tests\Fixtures\Livewire;

use Livewire\Attributes\Layout;
use TeamNiftyGmbH\DataTable\DataTable;
use TeamNiftyGmbH\DataTable\Htmlables\DataTableButton;
use Tests\Fixtures\Models\Post;

#[Layout('components.layouts.app')]
class ManySelectedActionsPostDataTable extends DataTable
{
    public array $enabledCols = [
        'title',
        'content',
    ];

    public bool $isSelectable = true;

    protected string $model = Post::class;

    protected function getSelectedActions(): array
    {
        return array_map(
            fn (int $i) => DataTableButton::make()->text('Action ' . $i)->color('blue'),
            range(1, 30)
        );
    }
}
