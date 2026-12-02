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
 * Validierungsregel, die einen eingegebenen Wert gegen einen gespeicherten Hash prüft.
 *
 * Typischer Einsatz ist die Bestätigung eines Passworts gegen den bestehenden Hash.
 * Nur Zeichenketten, die `Hash::check()` bestehen, gelten als gültig.
 */
class HashMatch implements ValidationRule
{
    /** @param string $hash The hash to check the value against */
    public function __construct(protected string $hash) {}

    /**
     * Prüft den Wert gegen den hinterlegten Hash und meldet bei Abweichung einen Fehler.
     *
     * @param  string  $attribute  Name des zu validierenden Formularfeldes.
     * @param  mixed  $value  Zu prüfender Eingabewert.
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail  Callback zur Meldung eines Validierungsfehlers.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! Hash::check($value, $this->hash)) {
            $fail('validation.hash')->translate();
        }
    }
}
