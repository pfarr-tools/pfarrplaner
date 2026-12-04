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
 *
 *
 * Pfarrplaner is based on the Laravel framework (https://laravel.com).
 * This file may contain code created by Laravel's scaffolding functions.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Validiert, dass mindestens eine verwaltete Kirchengemeinde Rechte erhält.
 *
 * Die Regel implementiert ValidationRule; passes() und message() bleiben als
 * öffentliche Helfer erhalten, damit bestehende Aufrufer unverändert funktionieren.
 */
class CreatedInLocalAdminDomainRule implements ValidationRule
{
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    /**
     * Führt die Validierung aus und meldet bei Bedarf den konfigurierten Fehler.
     *
     * @param  string  $attribute  Name des zu validierenden Attributes.
     * @param  mixed  $value  Zu validierender Wert.
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail  Callback zum Registrieren eines Fehlers.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $this->passes($attribute, $value)) {
            $fail($this->message());
        }
    }

    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        $user = Auth::user();
        if ($user === null) {
            return false;
        }
        if (! is_array($value)) {
            return false;
        }

        $cityIds = $user->adminCities->pluck('id');
        $pass = false;
        foreach ($cityIds as $cityId) {
            if (! is_int($cityId) && ! is_string($cityId)) {
                continue;
            }
            $entry = $value[$cityId] ?? null;
            if (is_array($entry) && ($entry['permission'] ?? 'n') != 'n') {
                $pass = true;
            }
        }

        return $pass;
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return 'Du musst mindestens für eine der von dir verwalteteten Kirchengemeinden Rechte vergeben, sonst kannst du den Benutzer nicht mehr verwalten.';
    }
}
