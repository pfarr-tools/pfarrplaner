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
 * UI-Modul für Ausgabeformate.
 *
 * Bietet den Zugang zu den Berichts-, Druck- und Exportansichten.
 */
class ExportsModule extends AbstractModule
{
    protected $title = 'Ausgabeformate';

    protected $icon = 'mdi mdi-printer';

    protected $defaultRoute = 'reports.list';

    /**
     * Ergänzt die Menüeinträge um die Ausgabeformate.
     *
     * Der Eintrag verweist auf die Berichtsübersicht und ist auf report*-Pfaden
     * aktiv.
     *
     * @param  array<int|string, mixed>  $items  Bereits vorhandene Menüeinträge.
     * @return array<int|string, mixed> Erweiterte Menüeinträge.
     */
    public function addItems(array $items): array
    {
        $items[] = [
            'text' => 'Ausgabeformate',
            'icon' => 'mdi mdi-printer',
            'url' => route('reports.list'),
            'active' => request()->is(['report*']),
            'inertia' => true,
        ];

        return $items;
    }
}
