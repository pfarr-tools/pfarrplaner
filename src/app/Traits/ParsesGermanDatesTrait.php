<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

namespace App\Traits;

use Carbon\Carbon;
use DateTimeInterface;

/**
 * Shared parsing of German date inputs used by the rite normalization traits.
 *
 * Putting the identical implementations in one trait keeps the interpretation of
 * "d.m.Y" and "d.m.Y H:i" consistent across baptism, wedding and funeral actions.
 */
trait ParsesGermanDatesTrait
{
    /**
     * Convert a date input to a Carbon date; empty input yields null.
     *
     * Existing Carbon instances are returned unchanged. Scalar values in German
     * "d.m.Y" notation are parsed with that exact format, all other values are
     * delegated to Carbon. No timezone conversion is applied to date-only values.
     *
     * @param  mixed  $value  Raw date input from a form or action payload.
     * @return Carbon|null Parsed date or null for empty input.
     */
    protected function parseDate($value): ?Carbon
    {
        if (empty($value)) {
            return null;
        }
        if ($value instanceof Carbon) {
            return $value;
        }

        /** @var string|int|float|DateTimeInterface $value */
        if (is_scalar($value) && preg_match('/^\d{2}\.\d{2}\.\d{4}$/', (string) $value) === 1) {
            return Carbon::createFromFormat('d.m.Y', (string) $value);
        }

        return Carbon::parse($value);
    }

    /**
     * Convert a German date-time input to a UTC Carbon instance; empty input yields null.
     *
     * Existing Carbon instances are returned unchanged. Scalar values in
     * "d.m.Y H:i" notation are interpreted in Europe/Berlin and converted to UTC;
     * the same timezone rule applies to all other parseable inputs.
     *
     * @param  mixed  $value  Raw date-time input from a form or action payload.
     * @return Carbon|null Parsed UTC date-time or null for empty input.
     */
    protected function parseDateTime($value): ?Carbon
    {
        if (empty($value)) {
            return null;
        }
        if ($value instanceof Carbon) {
            return $value;
        }

        /** @var string|int|float|DateTimeInterface $value */
        if (is_scalar($value) && preg_match('/^\d{2}\.\d{2}\.\d{4} \d{2}:\d{2}$/', (string) $value) === 1) {
            $parsed = Carbon::createFromFormat('d.m.Y H:i', (string) $value, 'Europe/Berlin');

            return ($parsed ?: Carbon::parse($value, 'Europe/Berlin'))->setTimezone('UTC');
        }

        return Carbon::parse($value, 'Europe/Berlin')->setTimezone('UTC');
    }
}
