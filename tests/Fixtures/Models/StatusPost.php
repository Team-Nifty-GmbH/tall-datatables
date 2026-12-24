<?php

namespace Tests\Fixtures\Models;

use Tests\Fixtures\Enums\LabeledStatus;

/**
 * A post whose title column holds the value of an enum.
 */
class StatusPost extends Post
{
    protected $table = 'posts';

    protected function casts(): array
    {
        return [
            'title' => LabeledStatus::class,
            'is_published' => 'boolean',
        ];
    }
}
