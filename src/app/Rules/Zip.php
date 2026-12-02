<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Validierungsregel für fünfstellige deutsche Postleitzahlen.
 *
 * Die ersten beiden Ziffern dürfen nicht `00` sein; die restlichen drei Ziffern können
 * beliebig gewählt werden.
 */
class Zip implements ValidationRule
{
    /**
     * Prüft den Wert gegen das Postleitzahlmuster.
     *
     * @param  string  $attribute  Name des zu validierenden Formularfeldes.
     * @param  mixed  $value  Zu prüfender Eingabewert.
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail  Callback zur Meldung eines Validierungsfehlers.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^([0]{1}[1-9]{1}|[1-9]{1}[0-9]{1})[0-9]{3}$/i', $value) !== 1) {
            $fail('validation.zip')->translate();
        }
    }
}
