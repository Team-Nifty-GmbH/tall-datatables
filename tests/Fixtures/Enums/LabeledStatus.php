<?php

namespace Tests\Fixtures\Enums;

enum LabeledStatus: string
{
    public function label(): string
    {
        return match ($this) {
            self::Done => 'Finished work',
            self::Draft => 'Rough sketch',
        };
    }
    case Done = 'done';
    case Draft = 'draft';
}
