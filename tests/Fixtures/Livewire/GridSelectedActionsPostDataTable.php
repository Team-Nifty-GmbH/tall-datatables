<?php

namespace Tests\Fixtures\Livewire;

class GridSelectedActionsPostDataTable extends ManySelectedActionsPostDataTable
{
    protected function getLayout(): string
    {
        return 'tall-datatables::layouts.grid';
    }
}
