<?php

namespace TeamNiftyGmbH\DataTable\Formatters;

use TeamNiftyGmbH\DataTable\Formatters\Contracts\Formatter;

class FloatFormatter implements Formatter
{
    public function __construct(public readonly bool $colored = false) {}

    public function format(mixed $value, array $context = []): string
    {
        if (is_null($value)) {
            return '';
        }

        $floatValue = (float) $value;

        // A float below 0.0001 casts to "2.4E-7", which hides its digits; those get spelled out to at most ten decimals.
        $plain = (string) abs($floatValue);
        if (str_contains($plain, 'E')) {
            $plain = number_format(abs($floatValue), 10, '.', '');
        }

        $decimals = fmod($floatValue, 1) === 0.0 ? 2 : (strlen(rtrim(substr($plain, strpos($plain, '.') + 1), '0')) ?: 2);
        $formatted = number_format($floatValue, $decimals, ',', '.');

        if (! $this->colored) {
            return $formatted;
        }

        if ($floatValue < 0) {
            return '<span class="text-red-600 dark:text-red-400">' . $formatted . '</span>';
        }

        if ($floatValue > 0) {
            return '<span class="text-green-600 dark:text-green-400">' . $formatted . '</span>';
        }

        return $formatted;
    }
}
