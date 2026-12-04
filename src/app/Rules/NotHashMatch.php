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
use Illuminate\Support\Facades\Hash;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Validierungsregel, die verlangt, dass ein Eingabewert nicht zu einem gespeicherten Hash passt.
 *
 * Damit lässt sich etwa verhindern, dass ein neues Passwort mit dem alten übereinstimmt.
 * Nicht-Zeichenketten gelten als zulässig, da sie keinen Hash treffen können.
 */
class NotHashMatch implements ValidationRule
{
    /** @param string $hash The hash to check the value against */
    public function __construct(protected string $hash) {}

    /**
     * Meldet einen Fehler, wenn der Wert dem hinterlegten Hash entspricht.
     *
     * @param  string  $attribute  Name des zu validierenden Formularfeldes.
     * @param  mixed  $value  Zu prüfender Eingabewert.
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail  Callback zur Meldung eines Validierungsfehlers.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && Hash::check($value, $this->hash)) {
            $fail('validation.not_hash')->translate();
        }
    }
}
