<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Data Table Namespace
    |--------------------------------------------------------------------------
    |
    | This is where new data tables will be created.
    |
    */

    'data_table_namespace' => config('livewire.class_namespace') . '\\DataTables',

    'view_path' => resource_path('views/livewire'),

    /*
    |--------------------------------------------------------------------------
    | Cache Key
    |--------------------------------------------------------------------------
    |
    | This is the cache key used to cache the data table models.
    |
    */

    'cache_key' => 'team-nifty.tall-datatables',

    'should_cache' => env('TALL_DATATABLES_CACHE', true),

    /*
    |--------------------------------------------------------------------------
    | Max Relation Column Values
    |--------------------------------------------------------------------------
    |
    | When a to-many relation attribute is enabled as a column (e.g. orders.total),
    | the relation is eager loaded for every row. Without a bound a single row can
    | pull thousands of related records into memory and exhaust the worker. This
    | caps how many related records are loaded per parent for such columns.
    | Set to 0 to disable the cap.
    |
    */

    'max_relation_column_values' => env('TALL_DATATABLES_MAX_RELATION_COLUMN_VALUES', 50),

    /*
    |--------------------------------------------------------------------------
    | Max Relation Column To-Many Hops
    |--------------------------------------------------------------------------
    |
    | Every to-many hop in a column path multiplies the loaded records by the cap
    | above, so orders.positions.tags.name already pulls 50^3 records per row.
    | How deep a column reaches is the user's decision though, so nothing is
    | capped by default. Set a number here to drop columns that chain more
    | to-many hops than an instance is willing to load.
    |
    | Independent of this, a path whose to-many hop returns to a model it has
    | already visited is always dropped. That circle is what a relation tree
    | lets a user click together by accident, never a column anybody wants.
    |
    */

    'max_relation_column_to_many_hops' => env('TALL_DATATABLES_MAX_RELATION_COLUMN_TO_MANY_HOPS', 0),

    /*
    |--------------------------------------------------------------------------
    | Max Rows Per Page
    |--------------------------------------------------------------------------
    |
    | Every row of a page is loaded, formatted and rendered in one request, so a
    | page has to end somewhere. This caps the rows of a page, the rows of an
    | opened group, the groups of a page and the cards loaded into a kanban lane.
    |
    */

    'max_per_page' => (int) env('TALL_DATATABLES_MAX_PER_PAGE', 1000),

    /*
    |--------------------------------------------------------------------------
    | Search Route
    |--------------------------------------------------------------------------
    |
    | The search route is used to search for models.
    | You should define your own route and set the name here.
    | This package provides a default controller where you cant point to.
    |
    */

    'search_route' => env('TALL_DATATABLES_SEARCH_ROUTE', ''),

    'models' => [
        'datatable_user_setting' => TeamNiftyGmbH\DataTable\Models\DatatableUserSetting::class,
    ],

    'scout' => [
        /*
        |----------------------------------------------------------------------
        | Ranking Score Threshold
        |----------------------------------------------------------------------
        |
        | When a model uses Meilisearch hybrid (semantic) search, results carry
        | a per-hit relevance score between 0 and 1. Set this to a float in that
        | range to drop hits below the threshold from the results. Leave it
        | null (default) to disable filtering and keep all hits.
        |
        */

        'ranking_score_threshold' => env('TALL_DATATABLES_RANKING_SCORE_THRESHOLD'),
    ],
];
