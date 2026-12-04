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

namespace App\Http\Controllers\DAV;

use App\Http\Controllers\Controller;
use App\Http\Controllers\DAV\Backends\AuthBackend;
use App\Http\Controllers\DAV\Backends\CalendarBackend;
use App\Http\Controllers\DAV\Backends\PrincipalBackend;
use Sabre\CalDAV\CalendarRoot;
use Sabre\CalDAV\Plugin as CalDAVPlugin;
use Sabre\DAV\Auth\Plugin as AuthPlugin;
use Sabre\DAV\Browser\Plugin as BrowserPlugin;
use Sabre\DAV\Server;
use Sabre\DAVACL\Plugin as DAVACLPlugin;
use Sabre\DAVACL\PrincipalCollection;

/**
 * CalDAV-Endpunkt auf Basis von SabreDAV.
 *
 * Baut Principal- und Kalender-Backends auf, registriert Authentifizierung,
 * CalDAV, ACL und Browser-Plugin und übergibt die Anfrage an den Sabre-Server.
 */
class DAVController extends Controller
{
    /**
     * Verarbeitet die aktuelle DAV-Anfrage im Sabre-Server.
     *
     * Die HTTP-Antwort wird direkt vom Sabre-Server geschrieben, daher gibt
     * diese Methode keinen Wert zurück.
     */
    public function handle(): void
    {
        $authBackend = new AuthBackend;
        /** @var string $appName */
        $appName = config('app.name');
        $authBackend->setRealm($appName.' DAV');

        $principalBackend = new PrincipalBackend;
        $calendarBackend = new CalendarBackend;

        $server = new Server([
            new PrincipalCollection($principalBackend),
            new CalendarRoot($principalBackend, $calendarBackend),
        ]);

        $server->setBaseUri('/dav');

        $server->addPlugin(new AuthPlugin($authBackend));
        $server->addPlugin(new CalDAVPlugin);
        $server->addPlugin(new DAVACLPlugin);
        $server->addPlugin(new BrowserPlugin);

        $server->start();
    }
}
