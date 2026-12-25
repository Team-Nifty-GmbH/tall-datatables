<?php

namespace TeamNiftyGmbH\DataTable\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use TeamNiftyGmbH\DataTable\Contracts\HasFrontendFormatter;

class BcFloat implements CastsAttributes, HasFrontendFormatter
{
    /**
     * This should return the name of the frontend formatter to use.
     * See javascript formatters in resources/js/formatters for available formatters.
     *
     * @param  null  ...$args
     */
    public static function getFrontendFormatter(...$args): string|array
    {
        return 'float';
    }

    /**
     * Cast the given value.
     */
    public function get(mixed $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($model->hasAttributeMutator($key) || $model->hasGetMutator($key)) {
            return $model->getAttributeValue($key);
        }

        // Not bcmod: a float like -1.3E-8 casts to scientific notation, which bcmath rejects.
        $value = is_numeric($value) ? (float) $value : 0.0;

        return fmod($value, 1) === 0.0
            ? round($value, 2)
            : $value;
    }

    /**
     * Prepare the given value for storage.
     */
    public function set(mixed $model, string $key, mixed $value, array $attributes): mixed
    {
        return $value;
    }
}
