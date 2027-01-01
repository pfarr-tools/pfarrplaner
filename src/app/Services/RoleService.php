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

namespace App\Services;

/**
 * Hält die im Programm fest verankerten Rollen- und Berechtigungskennungen.
 *
 * Über die Konstanten werden technische Rollen und Capabilities eindeutig
 * angesprochen, ohne Kennungen an mehreren Stellen zu wiederholen. Die
 * Zuordnung der Rollen zu Berechtigungen bleibt ausschließlich in
 * `config/roles.php` gepflegt.
 */
class RoleService
{
    public const ROLE_SUPER_ADMIN = 'Super-Administrator:in';

    public const ROLE_ADMIN = 'Administrator:in';

    public const ROLE_PASTOR = 'Pfarrer:in';

    public const ROLE_DEACON = 'Diakon:in';

    public const ROLE_PREDICANT = 'Prädikant:in';

    public const ROLE_SECRETARY = 'Gemeindesekretär:in';

    public const ROLE_CHURCH_ADMIN = 'Kirchenpflege';

    public const ROLE_WORSHIP_EDITOR = 'Gottesdienstbearbeiter:in';

    public const ROLE_LEAVE_EDITOR = 'Urlaubsbearbeiter:in';

    public const ROLE_CHURCH_COUNCIL = 'KGR';

    public const ROLE_OFFERING_ADMIN = 'Opferverwaltung';

    public const ROLE_STREAMING_EDITOR = 'Streaming-Bearbeiter:in';

    public const PERMISSION_ADMIN = 'admin';

    public const PERMISSION_USERS_EDIT = 'benutzer-bearbeiten';

    public const PERMISSION_USERS_LOCAL_LIST = 'benutzerliste-lokal-sehen';

    public const PERMISSION_LEAVE_EDIT_OTHERS = 'fremden-urlaub-bearbeiten';

    public const PERMISSION_SERVICE_HOLY_COMMUNION = 'gd-abendmahl-bearbeiten';

    public const PERMISSION_SERVICE_GENERAL = 'gd-allgemein-bearbeiten';

    public const PERMISSION_SERVICE_NOTES = 'gd-anmerkungen-bearbeiten';

    public const PERMISSION_SERVICE_EDIT = 'gd-bearbeiten';

    public const PERMISSION_SERVICE_RITES = 'gd-kasualien-bearbeiten';

    public const PERMISSION_SERVICE_RITES_READ = 'gd-kasualien-lesen';

    public const PERMISSION_SERVICE_RITES_STATS = 'gd-kasualien-nur-statistik';

    public const PERMISSION_SERVICE_CHILDREN = 'gd-kinderkirche-bearbeiten';

    public const PERMISSION_SERVICE_DELETE = 'gd-loeschen';

    public const PERMISSION_SERVICE_SACRISTAN = 'gd-mesner-bearbeiten';

    public const PERMISSION_SERVICE_OFFERING = 'gd-opfer-bearbeiten';

    public const PERMISSION_SERVICE_ORGANIST = 'gd-organist-bearbeiten';

    public const PERMISSION_SERVICE_PASTOR = 'gd-pfarrer-bearbeiten';

    public const PERMISSION_SERVICE_BAPTISM = 'gd-taufe-bearbeiten';

    public const PERMISSION_CHURCH_EDIT = 'kirche-bearbeiten';

    public const PERMISSION_SONGS_EDIT = 'lieder-bearbeiten';

    public const PERMISSION_SONGBOOKS_EDIT = 'liederbuecher-bearbeiten';

    public const PERMISSION_LOCATION_EDIT = 'ort-bearbeiten';

    public const PERMISSION_PARISH_EDIT = 'pfarramt-bearbeiten';

    public const PERMISSION_LEAVE_READ_PASTORS = 'pfarrer_urlaub_lesen';

    public const PERMISSION_ROLES_EDIT = 'rollen-bearbeiten';

    public const PERMISSION_LEAVE_READ = 'urlaub-lesen';

    public const PERMISSION_PREDICANT_SERVICES_CLAIM = 'predigerdienste-uebernehmen';

    public const PERMISSION_LEAVE_POOLS_EDIT = 'urlaubspools-verwalten';

    public const PERMISSION_MAINTENANCE_PATCH = 'wartungspatches-ausfuehren';

    public const PERMISSION_DUPLICATE_USERS_MANAGE = 'benutzer-duplikate-verwalten';
}
