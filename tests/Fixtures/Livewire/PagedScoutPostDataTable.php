<?php

namespace Tests\Fixtures\Livewire;

use Laravel\Scout\Builder;
use Livewire\Attributes\Layout;
use TeamNiftyGmbH\DataTable\DataTable;
use Tests\Fixtures\Models\SearchablePost;
use Tests\Fixtures\Support\PagedScoutBuilder;

#[Layout('components.layouts.app')]
class PagedScoutPostDataTable extends DataTable
{
    public array $enabledCols = [
        'title',
        'content',
        'is_published',
    ];

    public bool $isSelectable = true;

    public int $perPage = 2;

    public array $scoutOptions = [];

    protected string $model = SearchablePost::class;

    protected function getScoutSearch(): Builder
    {
        return (new PagedScoutBuilder(new SearchablePost(), $this->search))->options($this->scoutOptions);
    }
}
