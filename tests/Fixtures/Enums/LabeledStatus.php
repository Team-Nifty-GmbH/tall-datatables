<?php

namespace Tests\Fixtures\Enums;

enum LabeledStatus: string
{
    case Done = 'done';
    case Draft = 'draft';

    public function label(): string
    {
        return match ($this) {
            self::Done => 'Finished work',
            self::Draft => 'Rough sketch',
        };
    }
}
