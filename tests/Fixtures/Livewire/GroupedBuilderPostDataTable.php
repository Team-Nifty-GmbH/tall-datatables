<?php

namespace Tests\Fixtures\Livewire;

use Illuminate\Database\Eloquent\Builder;

class GroupedBuilderPostDataTable extends PostDataTable
{
    public array $enabledCols = [
        'is_published',
    ];

    protected function getBuilder(Builder $builder): Builder
    {
        return $builder->groupBy('is_published', 'posts.id');
    }
}
