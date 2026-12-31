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

namespace App\Actions;

use App\Actions\Concerns\RunsInTransaction;

/**
 * Gemeinsame Basis aller Anwendungsaktionen.
 *
 * Die Klasse hält die Flash-Nachrichten, die eine Aktion für die Anzeige nach
 * der Verarbeitung hinterlegt, und verpflichtet konkrete Aktionen zur Angabe
 * einer Zielroute.
 */
abstract class AbstractAction
{
    use RunsInTransaction;

    /** @var string[] Flash messages */
    public $messages = [];

    /**
     * Gibt die Route zurück, zu der nach Abschluss der Aktion weitergeleitet wird.
     *
     * Das Ziel wird von den konkreten Aktionen aus dem bearbeiteten Modell
     * abgeleitet.
     */
    abstract public function redirectTo(): string;
}
