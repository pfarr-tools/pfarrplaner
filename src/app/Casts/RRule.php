<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Recurr\Rule;

/**
 * @implements CastsAttributes<mixed, string>
 */
class RRule implements CastsAttributes
{
    /**
     * Cast the given value.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value == '') {
            return null;
        }

        return new Rule(is_string($value) ? $value : null);
    }

    /**
     * Prepare the given value for storage.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null || $value === '') {
            return '';
        }
        if (! is_object($value) || ! is_a($value, Rule::class)) {
            return '';
        }

        /** @var Rule $value */
        return $value->getString();
    }
}
