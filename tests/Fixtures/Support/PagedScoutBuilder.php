<?php

namespace Tests\Fixtures\Support;

use Laravel\Scout\Builder;

/**
 * Serves the hits of a title search page by page, the way a search engine answers
 * a request with limit and offset, without needing a running engine.
 */
class PagedScoutBuilder extends Builder
{
    public function raw()
    {
        $keys = $this->model->newQuery()
            ->where('title', 'like', '%' . $this->query . '%')
            ->orderBy($this->model->getKeyName())
            ->pluck($this->model->getKeyName());

        $limit = (int) data_get($this->options, 'limit', 20);
        $offset = (int) data_get($this->options, 'offset', 0);

        return [
            'hits' => $keys->slice($offset, $limit)
                ->map(fn ($key): array => [$this->model->getKeyName() => $key])
                ->values()
                ->all(),
            'estimatedTotalHits' => $keys->count(),
            'limit' => $limit,
            'offset' => $offset,
        ];
    }
}
