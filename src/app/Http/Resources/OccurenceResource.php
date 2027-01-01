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

namespace App\Http\Resources;

use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Serialize an occurence for calendar views.
 *
 * @property-read Service $event Event behind the occurence.
 * @property-read Carbon $start Start of the occurence.
 * @property-read Carbon $end End of the occurence.
 * @property-read int $id Identifier of the occurence.
 */
class OccurenceResource extends JsonResource
{
    /**
     * @return string CSS color value.
     */
    protected function getBackgroundColor()
    {
        if ($this->event->hidden !== null && $this->event->hidden !== 0) {
            return 'lightgray';
        }
        if (($this->event->event_class ?? '') !== 'service') {
            if ($this->event->is_allday) {
                return 'white';
            }

            return 'burlywood';
        }
        if (count($this->event->funerals) > 0) {
            if ($this->event->isMine) {
                return 'seagreen';
            }

            return 'darkgray';
        }
        if ($this->event->isMine) {
            return 'lightgreen';
        }

        return 'lightblue';
    }

    /**
     * @return string CSS color value.
     */
    protected function getColor()
    {
        if (count($this->event->funerals) > 0) {
            return 'white';
        }

        return 'black';
    }

    /**
     * @return string CSS color value.
     */
    protected function getBorderColor()
    {
        if (count($this->event->funerals) > 0 && $this->event->isMine) {
            return 'rgb(19, 185, 85)';
        }

        return '';
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $eventDate = $this->event->getAttribute('original_date') ?? $this->event->date;
        $eventEnd = $this->event->end;

        return [
            'id' => $this->event->slug,
            'title' => $this->event->titleText(false),
            'body' => $this->event->description ?? '',
            'location' => $this->event->locationText(),
            'start' => $this->start->setTimezone('Europe/Berlin')->format('Y-m-d H:i:s'),
            'end' => $this->end->setTimezone('Europe/Berlin')->format('Y-m-d H:i:s'),
            'calendar_id' => $this->event->city_id,
            'state' => 'Busy',
            'isReadOnly' => ! $this->event->isEditable,
            'isAllday' => (bool) $this->event->is_allday,
            'category' => $this->event->is_allday ? 'allday' : 'time',
            'customStyle' => [
                'color' => $this->getColor(),
                'backgroundColor' => $this->getBackgroundColor(),
                'borderColor' => $this->getBorderColor(),
            ],
            'raw' => [
                'occurence_id' => $this->id,
                'isRecurring' => ($this->event->rrule ?? '') !== '',
                'isFirstOccurence' => ($eventDate !== null && $this->start == $eventDate)
                    && ($eventEnd !== null && $this->end == $eventEnd),
                'rrule' => $this->event->rrule,
                'event_id' => $this->event->id,
                'event_slug' => $this->event->slug,
                'event_class' => $this->event->event_class,
                'description' => $this->event->descriptionText(),
            ],
        ];
    }
}
