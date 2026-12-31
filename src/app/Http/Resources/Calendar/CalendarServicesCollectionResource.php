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

namespace App\Http\Resources\Calendar;

use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * Sammlung von Gottesdiensten im Kalender, gruppiert nach Gemeinde.
 *
 * Die übergebenen Gottesdienste werden anhand ihrer city_id zu Listen
 * zusammengefasst; Einträge ohne gültige Gemeinde-ID werden übersprungen. Die
 * numerischen Schlüssel der Ressourcen bleiben erhalten.
 */
class CalendarServicesCollectionResource extends ResourceCollection
{
    public $collects = CalendarServiceResource::class;

    public readonly bool $preserveKeys;

    /**
     * Initialisiert die Sammlung so, dass die Schlüssel der Ressourcen erhalten bleiben.
     *
     * @param  mixed  $resource  Zu sammelnde Ressourcen.
     */
    public function __construct($resource)
    {
        parent::__construct($resource);
        $this->preserveKeys = true;
    }

    /**
     * Transform the resource collection into an array.
     *
     * @return array<int|string, mixed>
     */
    public function toArray(Request $request): array
    {

        $items = [];
        foreach ($this->collection ?? collect() as $item) {
            if ($item instanceof CalendarServiceResource) {
                $service = $item->resource;
                $resolved = $item->resolve($request);
            } elseif ($item instanceof Service) {
                $service = $item;
                $resolved = $item->toArray();
            } else {
                continue;
            }
            if (! $service instanceof Service) {
                continue;
            }
            $cityId = $service->city_id;
            if (! is_int($cityId) && ! is_string($cityId)) {
                continue;
            }
            $items[$cityId][] = $resolved;
        }

        return $items;
    }
}
