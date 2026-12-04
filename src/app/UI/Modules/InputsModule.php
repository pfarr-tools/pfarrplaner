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
 * UI-Modul für die Assistenten.
 *
 * Bietet den Einstieg in die geführten Eingabehilfen für Gottesdienste und
 * Kasualien.
 */
class InputsModule extends AbstractModule
{
    protected $title = 'Assistenten';

    protected $icon = 'mdi mdi-keyboard';

    /**
     * Ergänzt die Menüeinträge um die Assistenten.
     *
     * Der Eintrag ist auf input*-Pfaden aktiv.
     *
     * @param  array<int|string, mixed>  $items  Bereits vorhandene Menüeinträge.
     * @return array<int|string, mixed> Erweiterte Menüeinträge.
     */
    public function addItems(array $items): array
    {
        $items[] = [
            'text' => 'Assistenten',
            'icon' => 'mdi mdi-keyboard',
            'url' => route('inputs.index'),
            'active' => request()->is(['input*']),
            'inertia' => true,
        ];

        return $items;
    }
}
