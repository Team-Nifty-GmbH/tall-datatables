<?php

namespace Tests\Fixtures\Livewire;

use Illuminate\Database\Eloquent\Builder;
use TeamNiftyGmbH\DataTable\Traits\HasEloquentListeners;

class RestrictedScoutPostDataTable extends PagedScoutPostDataTable
{
    use HasEloquentListeners;

    protected function getBuilder(Builder $builder): Builder
    {
        return $builder->where('content', 'visible');
    }
}
