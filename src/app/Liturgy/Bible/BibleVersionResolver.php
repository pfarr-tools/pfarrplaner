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

namespace App\Liturgy\Bible;

use App\Models\People\User;
use Illuminate\Support\Arr;

/**
 * Ermittelt die Standard-Bibelübersetzung für eine Person.
 *
 * Eine gespeicherte Einstellung wird nur verwendet, wenn sie unter den
 * konfigurierten Übersetzungen existiert. Andernfalls gilt die erste
 * konfigurierte Übersetzung als Fallback. Ohne konfigurierte Übersetzungen
 * wird ein leerer String zurückgegeben.
 */
class BibleVersionResolver
{
    /**
     * Liefert die Standardübersetzung für die angegebene Person.
     *
     * @param  User|null  $user  Person, deren Einstellung berücksichtigt wird, oder null.
     * @return string Schlüssel der zu verwendenden Übersetzung.
     */
    public static function forUser(?User $user): string
    {
        /** @var array<array-key, mixed> $configured */
        $configured = Arr::wrap(config('bible.versions', []));
        /** @var string[] $versions */
        $versions = array_map('strval', array_keys($configured));
        if ($versions === []) {
            return '';
        }

        if ($user instanceof User) {
            /** @var mixed $setting */
            $setting = $user->getSetting('bibleTranslation');
            if (is_string($setting) && in_array($setting, $versions, true)) {
                return $setting;
            }
        }

        return (string) reset($versions);
    }
}
