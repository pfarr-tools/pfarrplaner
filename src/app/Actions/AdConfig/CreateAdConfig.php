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

namespace App\Actions\AdConfig;

use App\Actions\AbstractCreateAction;
use App\Architecture\ModuleRegistry;
use App\Contracts\AdConfig\CreatesAdConfigs;
use App\Events\Models\AdConfig\CreatedAdConfig;
use App\Models\Ads\AdConfig;
use App\Models\People\User;
use App\Models\Service;
use App\Publications\LegacyAdConfigBridge;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Legt eine Anzeigenkonfiguration für einen Gottesdienst an.
 *
 * Nach der Autorisierung wird die Gottesdienstkennung in die Eingaben
 * übernommen, die Konfiguration validiert und gespeichert und ein
 * CreatedAdConfig-Ereignis ausgelöst. Bei fehlender Berechtigung oder
 * ungültigen Eingaben bricht die Aktion ab.
 */
class CreateAdConfig extends AbstractCreateAction implements CreatesAdConfigs
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function create(User $user, Service $service, array $input): AdConfig
    {
        Gate::forUser($user)->authorize('create', [AdConfig::class, $service]);
        $input['service_id'] = $service->id;
        /** @var array<string, mixed> $input Validierte Eingabedaten. */
        $input = Validator::make($input, app(ModuleRegistry::class)->validationRulesFor(AdConfig::class))->validateWithBag('createAdConfig');
        $adConfig = AdConfig::create($input);
        CreatedAdConfig::dispatch($user, $adConfig);
        $bridge = app(LegacyAdConfigBridge::class);
        if ($bridge->supports($adConfig)) {
            $bridge->publish($adConfig, $service, $user);
        }

        return $adConfig;
    }
}
