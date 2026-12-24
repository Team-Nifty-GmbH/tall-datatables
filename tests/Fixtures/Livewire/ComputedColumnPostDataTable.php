<?php

namespace Tests\Fixtures\Livewire;

use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use TeamNiftyGmbH\DataTable\DataTable;
use Tests\Fixtures\Models\Post;

#[Layout('components.layouts.app')]
class ComputedColumnPostDataTable extends DataTable
{
    public array $enabledCols = [
        'title',
        'has_content',
        'comments_count',
        'user.name',
    ];

    public bool $isFilterable = true;

    public ?bool $isSearchable = true;

    protected string $model = Post::class;

    protected function getBuilder(Builder $builder): Builder
    {
        return $builder->selectRaw('posts.content IS NOT NULL AS has_content');
    }
}
