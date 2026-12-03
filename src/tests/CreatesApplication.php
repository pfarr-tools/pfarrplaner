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

namespace Tests;

use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Broadcast;
use Tests\Support\BroadcastAuthorizationBroadcaster;

/**
 * Trait CreatesApplication
 */
trait CreatesApplication
{
    /**
     * Erzeugt die Anwendung und ersetzt den Null-Broadcaster durch einen Test-Broadcaster.
     *
     * Der Null-Broadcaster autorisiert keine Kanäle und antwortet mit leerer 200. Für
     * Tests wird stattdessen ein Broadcaster verwendet, der die registrierten
     * Channel-Callbacks prüft und keine externen Dienste kontaktiert. Die Channel-
     * Callbacks werden beim Booten registriert und daher auf dem Ersatz-Treiber
     * erneut registriert.
     *
     * @return Application Die bootstrapte Testanwendung.
     */
    public function createApplication(): Application
    {
        /** @var Application $app */
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        Broadcast::extend('null', static fn (): Broadcaster => new BroadcastAuthorizationBroadcaster);
        Broadcast::forgetDrivers();
        require base_path('routes/channels.php');

        return $app;
    }
}
