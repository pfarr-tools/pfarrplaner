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

namespace App\HomeScreen\Tabs;

use App\Models\People\User;
use App\Services\BackupStatusService;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Startbildschirm-Reiter mit einer Übersicht der Backups.
 *
 * Der Reiter ist nur für Administrator:innen verfügbar und zeigt Ziele und
 * Snapshot-Informationen aus der von der Backup-CLI exportierten Statusdatei.
 * Ohne Statusdatei bleibt der Hinweis auf die Kommandozeile sichtbar.
 */
class AdminBackupHomeScreenTab extends AbstractHomeScreenTab
{
    protected $title = 'Backups';

    protected $description = 'Übersicht über den Status der Backups';

    protected $config = [];

    /**
     * Prüft, ob der Reiter für den übergebenen oder angemeldeten Benutzer verfügbar ist.
     *
     * @param  User|null  $user  Benutzer oder null für den angemeldeten Benutzer.
     * @return bool true für Administrator:innen.
     */
    public function isAvailable(?User $user = null): bool
    {
        return ($user ?? $this->user())->isAdmin;
    }

    /**
     * Ergänzt die Reiterdaten um die Backup-Übersicht.
     *
     * @param  array<string, mixed>  $data  Zusätzliche Reiterdaten.
     * @return array<string, mixed>|JsonResource Reiterdaten mit den Schlüsseln backups und backupOverview.
     */
    public function toArray($data = [])
    {
        $overview = app(BackupStatusService::class)->overview();

        $data['backups'] = $overview['targets'];
        $data['backupOverview'] = [
            'hasStatus' => $overview['available'],
            'generatedAt' => $overview['generatedAt'],
        ];

        return parent::toArray($data);
    }
}
