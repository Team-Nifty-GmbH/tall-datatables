<?php

namespace Tests\Fixtures\Support;

use Laravel\Scout\Builder;

/**
 * Serves the hits of a title search page by page, the way a search engine answers
 * a request with limit and offset, without needing a running engine.
 *
 * With the option hybrid it fills up with every other row as soon as the title hits do
 * not cover the limit, the way Meilisearch adds semantic neighbours.
 */
class PagedScoutBuilder extends Builder
{
    /** @var array<int, int> the limit of every request */
    public static array $requestedLimits = [];

    public function raw()
    {
        $titles = $this->model->newQueryWithoutScopes()
            ->where('title', 'like', '%' . $this->query . '%')
            ->orderBy($this->model->getKeyName())
            ->pluck('title', $this->model->getKeyName());

        $limit = (int) data_get($this->options, 'limit', 20);
        $offset = (int) data_get($this->options, 'offset', 0);
        static::$requestedLimits[] = $limit;

        $isHybrid = array_key_exists('hybrid', $this->options);
        if ($isHybrid && $offset + $limit > $titles->count()) {
            $titles = $titles->union(
                $this->model->newQueryWithoutScopes()->pluck('title', $this->model->getKeyName())
            );
        }

        $keys = $titles->keys();

        return array_merge($isHybrid ? ['semanticHitCount' => 0] : [], [
            'hits' => $keys->slice($offset, $limit)
                ->map(fn (int $key, int $rank): array => array_merge(
                    [
                        $this->model->getKeyName() => $key,
                        '_rankingScore' => 1 - $rank / 100,
                    ],
                    array_key_exists('attributesToHighlight', $this->options)
                        ? ['_formatted' => ['title' => str_replace($this->query, '<mark>' . $this->query . '</mark>', $titles[$key])]]
                        : []
                ))
                ->values()
                ->all(),
            'estimatedTotalHits' => data_get($this->options, 'estimate') ?? $keys->count(),
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }
}
