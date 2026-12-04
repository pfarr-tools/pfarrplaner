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

namespace App\Traits;

use App\Services\LiturgyService;

/**
 * Ergänzt Modelle um liturgische Informationen zum jeweiligen Datum.
 *
 * Die Informationen werden über den LiturgyService geladen, für alternative Proprien
 * anhand des Proprium-Codes und sonst anhand des Datums. Ergebnisse werden pro Instanz
 * zwischengespeichert.
 */
trait HasLiturgicalInfo
{
    /** @var array<string, mixed>|null */
    protected $cachedLiturgicalInfo = null;

    /**
     * Add liturgy attribute
     *
     * @return array<string, mixed>
     */
    public function getLiturgicalInfoAttribute(): array
    {
        if ($this->cachedLiturgicalInfo !== null) {
            return $this->cachedLiturgicalInfo;
        }
        if (! $this->isAlternateProprium) {
            $litInfo = ((LiturgyService::getLiturgyInfoByDate($this->date) ?? [])[0] ?? []);
        } else {
            $litInfo = (LiturgyService::getLiturgyByAltPropriumCode($this->alt_proprium) ?? []);
        }
        if ($litInfo) {
            $this->cachedLiturgicalInfo = $litInfo;
        }

        return $litInfo;
    }

    /**
     * Return the liturgical date, falling back to the service date when alternate metadata is incomplete.
     *
     * @return mixed
     */
    public function getLiturgicalInfoDateAttribute()
    {
        return $this->isAlternateProprium ? ($this->liturgical_info['isoDate'] ?? $this->date) : $this->date;
    }

    /**
     * Determine whether alternate proprium metadata is present.
     *
     * @return bool Whether the service uses an alternate proprium.
     */
    public function getIsAlternatePropriumAttribute(): bool
    {
        return $this->alt_proprium !== null;
    }
}
