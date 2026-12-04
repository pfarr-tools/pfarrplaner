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
 * Validierungsregel für Telefonnummern.
 *
 * Erlaubt Zeichenketten mit mindestens sieben Zeichen aus Ziffern, Klammern, Leerzeichen,
 * Punkten, Bindestrichen und Schrägstrichen sowie einem optionalen Plus am Anfang.
 */
class PhoneNumber implements ValidationRule
{
    /**
     * Prüft die Zeichenkette gegen das Telefonnummernmuster.
     *
     * @param  string  $attribute  Name des zu validierenden Formularfeldes.
     * @param  mixed  $value  Zu prüfender Eingabewert.
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail  Callback zur Meldung eines Validierungsfehlers.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^([0-9s(+][0-9\.-\/ ()]{7,})$/i', $value) !== 1) {
            $fail('validation.phone_number')->translate();
        }
    }
}
