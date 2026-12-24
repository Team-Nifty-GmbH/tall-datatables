<?php

namespace Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Relations\HasOne;

class UserWithLatestPost extends User
{
    protected $table = 'users';

    public function latestPost(): HasOne
    {
        return $this->hasOne(Post::class, 'user_id')->latestOfMany();
    }
}
