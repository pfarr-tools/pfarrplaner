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
 * UI-Modul für die Information über Pfarrplaner.
 *
 * Der Menütitel wird aus dem konfigurierten Anwendungsnamen gebildet, damit
 * Installationen mit eigenem Namen ihn wiedererkennen.
 */
class InfoModule extends AbstractModule
{
    protected $title = 'Über Pfarrplaner';

    protected $icon = 'mdi mdi-information';

    protected $defaultRoute = 'about';

    /**
     * Bildet den Modultitel aus dem konfigurierten Anwendungsnamen.
     *
     * @param  array<string, mixed>  $config  Modulkonfiguration.
     * @return void
     */
    public function __construct(array $config)
    {
        parent::__construct($config);
        $appName = config('app.name');
        $this->title = 'Über '.(is_string($appName) ? $appName : '');
    }

    /**
     * Ergänzt die Menüeinträge um die Über-Seite.
     *
     * Der Titel enthält den konfigurierten Anwendungsnamen.
     *
     * @param  array<int|string, mixed>  $items  Bereits vorhandene Menüeinträge.
     * @return array<int|string, mixed> Erweiterte Menüeinträge.
     */
    public function addItems(array $items): array
    {
        $appName = config('app.name');
        $items[] = [
            'text' => 'Über '.(is_string($appName) ? $appName : ''),
            'icon' => 'mdi mdi-information',
            'url' => route('about'),
            'active' => request()->is(['about']),
            'inertia' => true,
        ];

        return $items;
    }
}
