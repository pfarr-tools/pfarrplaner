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

namespace App\Events\Models\Poolmaster;

use App\Models\Leave\Poolmaster;
use App\Models\People\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Meldet das Anlegen eines Poolverwalters durch einen Benutzer; der Event trägt den auslösenden Benutzer und den neu angelegten Datensatz für nachgelagerte Listener.
 */
class CreatedPoolmaster implements ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** @var User */
    protected $user;

    /** @var Poolmaster */
    protected $poolmaster;

    /**
     * Speichert den auslösenden Benutzer und den betroffenen Datensatz, damit Listener darauf zugreifen können.
     *
     * @param  User  $user  Der Benutzer, der das Ereignis ausgelöst hat.
     * @param  Poolmaster  $poolmaster  Der Poolverwalter, der vom Ereignis betroffen ist.
     * @return void
     */
    public function __construct(User $user, Poolmaster $poolmaster)
    {
        $this->user = $user;
        $this->poolmaster = $poolmaster;
    }
}
