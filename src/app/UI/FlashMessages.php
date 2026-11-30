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

/**
 * Created by PhpStorm.
 * User: Christoph Fischer
 * Date: 06.12.2019
 * Time: 15:04
 */

namespace App\UI;

use Illuminate\Support\Facades\Session;

/**
 * Class FlashMessages
 */
class FlashMessages
{
    /**
     * @return int
     */
    public static function count()
    {
        return count(self::all());
    }

    /**
     * Gibt alle aus der Session stammenden Flash-Nachrichten zurück.
     *
     * @return array<int, array{text: mixed, class: string}> Nachrichten mit Text und Klasse
     */
    public static function all()
    {
        $msg = [];

        foreach (['success', 'error', 'warning', 'info'] as $class) {
            if ((bool) Session::get($class)) {
                $messages = Session::get($class);
                $messages = is_array($messages) ? $messages : [$messages];
            } else {
                $messages = [];
            }
            foreach ($messages as $message) {
                $msg[] = [
                    'text' => $message,
                    'class' => $class,
                ];
            }
        }

        return $msg;
    }
}
