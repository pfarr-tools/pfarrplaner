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

namespace App\UI\Modules;

/**
 * Liefert die Modulkonfiguration für Menü und Benutzereinstellungen.
 *
 * Die Modulgruppen werden aus config('modules.groups') gelesen und in eine
 * Struktur für das Frontend überführt; zusätzlich wird die Standardaktivierung
 * aller Module erzeugt.
 */
class Modules
{
    /**
     * Get all available modules
     *
     * @return array<string, list<array{key: string, title: string, icon: string, color: string, defaultRoute: string}>> Module data grouped by group title.
     */
    public static function tree(): array
    {
        $tree = [];
        /** @var array<string, array<int, class-string<AbstractModule>>> $groups */
        $groups = config('modules.groups');
        foreach ($groups as $title => $group) {
            $tree[$title] = [];
            foreach ($group as $class) {
                /** @var AbstractModule $module */
                $module = new $class([]);
                $tree[$title][] = [
                    'key' => $module->getKey(),
                    'title' => $module->getTitle(),
                    'icon' => $module->getIcon(),
                    'color' => $module->getColor(),
                    'defaultRoute' => $module->getDefaultRoute(),
                ];
            }
        }

        return $tree;
    }

    /**
     * Get the default module configuration
     *
     * @return array<string, int> Default activation state by module key.
     */
    public static function defaultConfig(): array
    {
        $config = [];
        /** @var array<string, array<int, class-string<AbstractModule>>> $groups */
        $groups = config('modules.groups');
        foreach ($groups as $title => $group) {
            foreach ($group as $class) {
                /** @var AbstractModule $module */
                $module = new $class([]);
                $config[$module->getKey()] = 1;
            }
        }

        return $config;

    }
}
