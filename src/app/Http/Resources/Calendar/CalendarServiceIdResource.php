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
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ressource für Gottesdienst-Verweise im Kalender.
 *
 * Liefert ID, Slug, Gemeinde-ID und Bearbeitbarkeit eines Gottesdienstes. Der
 * Konstruktor erhält die numerischen Schlüssel, damit Sammlungen die
 * Reihenfolge der Gottesdienste nicht verändern.
 */
class CalendarServiceIdResource extends JsonResource
{
    public readonly bool $preserveKeys;

    /**
     * Create a resource that keeps numeric keys intact during collection responses.
     *
     * @param  mixed  $resource  Service instance represented by this resource.
     */
    public function __construct($resource)
    {
        parent::__construct($resource);
        $this->preserveKeys = true;
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Service $service */
        $service = $this->resource;

        return [
            'id' => $service->id,
            'slug' => $service->slug,
            'city_id' => $service->city_id,
            'isEditable' => $service->isEditable,
        ];
    }
}
