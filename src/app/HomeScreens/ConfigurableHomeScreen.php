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

namespace App\HomeScreens;

use App\HomeScreen\Tabs\HomeScreenTabFactory;
use Illuminate\Support\Facades\Auth;

/**
 * Konfigurierbarer Startbildschirm.
 *
 * Rendert die vom Benutzer ausgewählten Reiter in der gespeicherten Reihenfolge
 * und übergibt deren Konfiguration an die View.
 */
class ConfigurableHomeScreen extends AbstractHomeScreen
{
    /**
     * Rendert den Startbildschirm mit den aktiven Reitern des Benutzers.
     *
     * Ohne angemeldeten Benutzer wird der Zugriff mit HTTP 403 verweigert.
     * Die Einstellungen homeScreenTabs und homeScreenTabsConfig bestimmen
     * Auswahl und Konfiguration der Reiter.
     *
     * @return mixed Gerenderte View mit tabs, user und config.
     */
    public function render()
    {
        $user = Auth::user();
        if ($user === null) {
            abort(403);
        }
        $tabsSetting = $user->getSetting('homeScreenTabs');
        $activeTabs = explode(',', is_string($tabsSetting) ? $tabsSetting : '');
        $configSetting = $user->getSetting('homeScreenTabsConfig');
        /** @var array<string, mixed> $config */
        $config = is_array($configSetting) ? $configSetting : [];
        $tabs = HomeScreenTabFactory::get($config, $activeTabs);

        return $this->renderView('homescreen.configurable', compact('tabs', 'user', 'config'));
    }
}
