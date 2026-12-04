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

namespace App\HomeScreen\Tabs;

use App\Models\People\User;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Erzeugt die Reiter des Startbildschirms aus der Benutzerkonfiguration.
 *
 * Die Reiterklassen werden über das Dateisystem gefunden, instanziiert und auf
 * Verfügbarkeit geprüft. Die Factory liefert alle Reiter, eine gefilterte
 * Auswahl oder die Daten eines einzelnen Reiters.
 */
class HomeScreenTabFactory
{
    /**
     * Erzeugt die für den Benutzer verfügbaren Startbildschirm-Reiter.
     *
     * Die Reiter werden aus den Klassendateien gefunden, alphabetisch nach
     * Titel sortiert und auf ihre Verfügbarkeit geprüft. Ist ein Filter
     * übergeben, bleiben nur die genannten Reiterschlüssel übrig.
     *
     * @param  array<string, mixed>  $config  Konfiguration aller Reiter.
     * @param  list<string>  $filter  Gewünschte Reiterschlüssel oder leer für alle.
     * @param  User|null  $user  Benutzer oder null für den angemeldeten Benutzer.
     * @return array<string, AbstractHomeScreenTab> Reiter nach Schlüssel.
     */
    public static function get(array $config, array $filter = [], ?User $user = null)
    {
        $homeScreenTabs = [];
        $files = glob(app_path('HomeScreen/Tabs/*HomeScreenTab.php')) ?: [];
        foreach ($files as $file) {
            if (basename($file, 'HomeScreenTab.php') != 'Abstract') {
                $key = lcfirst(basename($file, 'HomeScreenTab.php'));
                if (! isset($config[$key])) {
                    $config[$key] = [];
                }
                $class = 'App\\HomeScreen\\Tabs\\'.basename($file, '.php');
                /** @var class-string<AbstractHomeScreenTab> $class */
                /** @var AbstractHomeScreenTab $object */
                $object = new $class($config);
                if ($object->isAvailable($user)) {
                    $homeScreenTabs[$object->getTitle()] = $object;
                }
            }
        }
        ksort($homeScreenTabs);
        $tabs = [];
        foreach ($homeScreenTabs as $tab) {
            $tabs[$tab->getKey()] = $tab;
        }
        if (count($filter) > 0) {
            $allTabs = $tabs;
            $tabs = [];
            foreach ($filter as $tab) {
                if (isset($allTabs[$tab])) {
                    $tabs[$tab] = $allTabs[$tab];
                }
            }
        }

        return $tabs;
    }

    /**
     * Liefert die Daten genau eines konfigurierten Reiters.
     *
     * Der Reiter wird anhand seines Typs instanziiert; ist er für den
     * angemeldeten Benutzer nicht verfügbar, wird null zurückgegeben. Das
     * Ergebnis enthält zusätzlich Konfiguration, Schlüssel und Index.
     *
     * @param  array<string, mixed>  $tab  Reiterdefinition mit type und config.
     * @param  int|string  $tabIndex  Index des Reiters in der Konfiguration.
     * @return array<string, mixed>|JsonResource|null Reiterdaten oder null.
     *
     * @throws \Exception Wenn die Reiterklasse nicht gefunden wird.
     */
    public static function getOne($tab, $tabIndex)
    {
        /** @var string $tabType */
        $tabType = $tab['type'];
        $class = 'App\\HomeScreen\\Tabs\\'.ucfirst($tabType.'HomeScreenTab');
        if (class_exists($class) && is_subclass_of($class, AbstractHomeScreenTab::class)) {
            /** @var array<string, mixed> $tabConfig */
            $tabConfig = $tab['config'];
            $tabObject = new $class($tabConfig);
            if (! $tabObject->isAvailable()) {
                return null;
            }
        } else {
            throw new \Exception('Class not found: '.$class);
        }
        /** @var AbstractHomeScreenTab $tabObject */
        $result = $tabObject->toArray();
        if ($result instanceof JsonResource) {
            $resourceData = $result->resource;
            if (! is_array($resourceData)) {
                throw new \UnexpectedValueException('Home screen tab resource must contain an array.');
            }
            $resourceData['config'] = $tab['config'];
            $resourceData['key'] = $tabObject->getKey().$tabIndex;
            $resourceData['index'] = $tabIndex;
            $result->resource = $resourceData;

            return $result;
        }
        $result['config'] = $tab['config'];
        /** @var string $resultType */
        $resultType = $result['type'];
        $result['key'] = $resultType.$tabIndex;
        $result['index'] = $tabIndex;

        return $result;
    }

    /**
     * Liefert die Anzahl der Einträge eines einzelnen Reiters.
     *
     * Ist der Reiter für den angemeldeten Benutzer nicht verfügbar, wird null
     * zurückgegeben.
     *
     * @param  array<string, mixed>  $tab  Reiterdefinition mit type und config.
     * @param  int|string  $tabIndex  Index des Reiters in der Konfiguration.
     * @return int|null Anzahl oder null bei fehlender Verfügbarkeit.
     *
     * @throws \Exception Wenn die Reiterklasse nicht gefunden wird.
     */
    public static function getCount($tab, $tabIndex)
    {
        /** @var string $tabType */
        $tabType = $tab['type'];
        $class = 'App\\HomeScreen\\Tabs\\'.ucfirst($tabType.'HomeScreenTab');
        if (class_exists($class) && is_subclass_of($class, AbstractHomeScreenTab::class)) {
            /** @var array<string, mixed> $tabConfig */
            $tabConfig = $tab['config'];
            /** @var AbstractHomeScreenTab $tabObject */
            $tabObject = new $class($tabConfig);
            if (! $tabObject->isAvailable()) {
                return null;
            }
        } else {
            throw new \Exception('Class not found: '.$class);
        }

        return $tabObject->getCount();
    }

    /**
     * Liefert alle für den angemeldeten Benutzer verfügbaren Reiter.
     *
     * @param  array<string, mixed>  $config  Konfiguration aller Reiter.
     * @return array<string, AbstractHomeScreenTab> Reiter nach Schlüssel.
     */
    public static function all(array $config)
    {
        return self::get($config, []);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function available(?User $user = null): array
    {
        $tabs = self::get([], [], $user);
        $available = [];
        /**
         * @var string $key
         * @var AbstractHomeScreenTab $tab
         */
        foreach ($tabs as $key => $tab) {
            if ($tab->isAvailable()) {
                $available[$key] = [
                    'type' => $key,
                    'title' => $tab->getTitle(),
                    'description' => $tab->getDescription(),
                    'config' => $tab->getConfig(),
                ];
            }
        }

        return $available;
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $tabsConfig  Tab definitions.
     * @return array<int|string, string>
     */
    public static function getTitles($tabsConfig)
    {
        $titles = [];
        foreach ($tabsConfig as $tabIndex => $tab) {
            /** @var string $tabType */
            $tabType = $tab['type'];
            $class = 'App\\HomeScreen\\Tabs\\'.ucfirst($tabType.'HomeScreenTab');
            if (class_exists($class) && is_subclass_of($class, AbstractHomeScreenTab::class)) {
                /** @var array<string, mixed> $tabConfig */
                $tabConfig = $tab['config'];
                /** @var AbstractHomeScreenTab $tabObject */
                $tabObject = new $class($tabConfig);
                $titles[$tabIndex] = $tabObject->getTitle();
            } else {
                throw new \Exception('Class not found: '.$class);
            }

        }

        return $titles;
    }
}
