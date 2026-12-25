<?php

namespace Tests\Fixtures\Livewire;

use Illuminate\Database\Eloquent\Builder;

class BrokenQueryPostDataTable extends PositiveEmptyPostDataTable
{
    protected function getBuilder(Builder $builder): Builder
    {
        return $builder->whereRaw('column_that_is_not_there = 1');
    }
}
