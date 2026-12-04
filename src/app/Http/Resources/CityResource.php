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

use App\Models\Places\City;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ressource für Gemeinden in JSON-API-Antworten.
 *
 * Die Feldmenge ist ausdrücklich begrenzt. OAuth-Tokens, Integrationsschlüssel
 * und Bankverbindungsdaten werden nicht aufgenommen; für die konfigurierten
 * Integrationen werden ausschließlich boolesche Zustandsfelder geliefert.
 * Damit bleibt die Serialisierung auch dann sicher, wenn ein Aufrufer das
 * Modell ohne Berücksichtigung von `$hidden` weiterreicht.
 */
class CityResource extends JsonResource
{
    /**
     * Transformiere eine Gemeinde in die für Clients freigegebene Feldmenge.
     *
     * @param  Request  $request  Aktuelle Anfrage.
     * @return array<string, mixed> Freigegebene Gemeindefelder.
     */
    public function toArray(Request $request): array
    {
        /** @var City $city */
        $city = $this->resource;

        return [
            'id' => $city->id,
            'name' => $city->name,
            'official_name' => $city->official_name,
            'logo' => $city->logo,
            'homepage' => $city->homepage,
            'public_events_calendar_url' => $city->public_events_calendar_url,
            'parent_id' => $city->parent_id,
            'is_org' => $city->is_org,
            'default_ministries' => $city->default_ministries,
            'podcast_title' => $city->podcast_title,
            'podcast_logo' => $city->podcast_logo,
            'podcast_owner_name' => $city->podcast_owner_name,
            'podcast_owner_email' => $city->podcast_owner_email,
            'sermon_default_image' => $city->sermon_default_image,
            'youtube_channel_url' => $city->youtube_channel_url,
            'youtube_active_stream_id' => $city->youtube_active_stream_id,
            'youtube_passive_stream_id' => $city->youtube_passive_stream_id,
            'youtube_auto_startstop' => $city->youtube_auto_startstop,
            'youtube_cutoff_days' => $city->youtube_cutoff_days,
            'youtube_self_declared_for_children' => $city->youtube_self_declared_for_children,
            'default_offering_goal' => $city->default_offering_goal,
            'default_offering_description' => $city->default_offering_description,
            'default_funeral_offering_goal' => $city->default_funeral_offering_goal,
            'default_funeral_offering_description' => $city->default_funeral_offering_description,
            'default_wedding_offering_goal' => $city->default_wedding_offering_goal,
            'default_wedding_offering_description' => $city->default_wedding_offering_description,
            'default_offering_url' => $city->default_offering_url,
            'electronic_offering_signatures' => $city->electronic_offering_signatures,
            'op_domain' => $city->op_domain,
            'communiapp_url' => $city->communiapp_url,
            'communiapp_default_group_id' => $city->communiapp_default_group_id,
            'communiapp_use_outlook' => $city->communiapp_use_outlook,
            'communiapp_use_op' => $city->communiapp_use_op,
            'konfiapp_default_type' => $city->konfiapp_default_type,
            'hasGoogleToken' => $city->hasGoogleToken,
            'hasKonfiAppKey' => $city->hasKonfiAppKey,
            'hasCommuniAppToken' => $city->hasCommuniAppToken,
        ];
    }
}
