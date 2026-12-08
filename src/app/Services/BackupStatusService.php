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

use Carbon\Carbon;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Facades\Storage;

/**
 * Liest die von der Backup-CLI exportierte Übersicht über Ziele und Snapshots.
 *
 * Die Anwendung hat keinen Zugriff auf backup.yaml, die Restic-Passwörter oder
 * den Docker-Socket. Die CLI schreibt deshalb eine bereinigte Statusdatei in
 * das geteilte Backup-Volume. Dieser Dienst validiert die Datei und bereitet
 * die Einträge für die Darstellung im Admin-Reiter auf; er verändert keine
 * Backups und löst keine Restic-Befehle aus.
 */
class BackupStatusService
{
    /**
     * Liefert die aktuelle Backup-Übersicht.
     *
     * Fehlt die Statusdatei oder ist ihr Inhalt ungültig, wird eine leere,
     * aber klar als nicht vorhanden gekennzeichnete Übersicht geliefert.
     *
     * @return array{available: bool, generatedAt: string|null, targets: array<int, array<string, mixed>>}
     */
    public function overview(): array
    {
        $diskName = config('backup.status_disk');
        $fileName = config('backup.status_file');
        if (! is_string($diskName) || $diskName === '' || ! is_string($fileName) || $fileName === '') {
            return $this->emptyOverview();
        }

        $disk = Storage::disk($diskName);
        if (! $disk->exists($fileName)) {
            return $this->emptyOverview();
        }

        $contents = $disk->get($fileName);
        if (! is_string($contents)) {
            return $this->emptyOverview();
        }

        $document = json_decode($contents, true);
        if (! is_array($document)) {
            return $this->emptyOverview();
        }

        return $this->mapDocument($document);
    }

    /**
     * Erzeugt eine leere Übersicht ohne Statusdatei.
     *
     * @return array{available: bool, generatedAt: string|null, targets: array<int, array<string, mixed>>}
     */
    private function emptyOverview(): array
    {
        return [
            'available' => false,
            'generatedAt' => null,
            'targets' => [],
        ];
    }

    /**
     * Wandelt das validierte Statusdokument in darstellbare Zeilen um.
     *
     * @param  array<mixed>  $document  Inhalt der Statusdatei.
     * @return array{available: bool, generatedAt: string|null, targets: array<int, array<string, mixed>>}
     */
    private function mapDocument(array $document): array
    {
        $rawTargets = $document['targets'] ?? null;
        if (! is_array($rawTargets)) {
            return $this->emptyOverview();
        }

        $targets = [];
        foreach ($rawTargets as $rawTarget) {
            if (! is_array($rawTarget)) {
                continue;
            }
            $name = $rawTarget['name'] ?? null;
            if (! is_string($name) || $name === '') {
                continue;
            }

            $snapshots = $this->mapSnapshots($rawTarget['snapshots'] ?? null);
            $newest = $snapshots[0] ?? null;
            $targets[] = [
                'name' => $name,
                'type' => $this->stringValue($rawTarget['type'] ?? null),
                'enabled' => ($rawTarget['enabled'] ?? false) === true,
                'required' => ($rawTarget['required'] ?? false) === true,
                'destination' => $this->stringValue($rawTarget['destination'] ?? null),
                'reachable' => ($rawTarget['reachable'] ?? false) === true,
                'healthy' => ($rawTarget['healthy'] ?? false) === true,
                'amount' => count($snapshots),
                'newest' => $newest === null ? null : $this->formatTime($newest['time']),
                'newestBackupId' => $newest === null ? null : $this->stringValue($newest['backupId']),
            ];
        }

        return [
            'available' => true,
            'generatedAt' => $this->formatTime($this->stringValue($document['generated_at'] ?? null)),
            'targets' => $targets,
        ];
    }

    /**
     * Liest die Snapshots eines Ziels und sortiert sie nach Zeit absteigend.
     *
     * @param  mixed  $rawSnapshots  Rohwert aus der Statusdatei.
     * @return list<array{time: string, backupId: string|null}>
     */
    private function mapSnapshots(mixed $rawSnapshots): array
    {
        if (! is_array($rawSnapshots)) {
            return [];
        }

        $snapshots = [];
        foreach ($rawSnapshots as $rawSnapshot) {
            if (! is_array($rawSnapshot)) {
                continue;
            }
            $time = $rawSnapshot['time'] ?? null;
            if (! is_string($time) || $time === '') {
                continue;
            }
            $snapshots[] = [
                'time' => $time,
                'backupId' => $this->stringValue($rawSnapshot['backup_id'] ?? null),
            ];
        }

        usort($snapshots, static function (array $left, array $right): int {
            return strcmp($right['time'], $left['time']);
        });

        return $snapshots;
    }

    /**
     * Liefert einen Textwert oder null, wenn der Wert kein Text ist.
     *
     * @param  mixed  $value  Zu prüfender Wert.
     * @return string|null Textwert oder null.
     */
    private function stringValue(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Formatiert einen UTC-Zeitstempel für die Anzeige in Europe/Berlin.
     *
     * @param  string|null  $value  ISO-8601-Zeitstempel aus der Statusdatei.
     * @return string|null Formatierter Zeitstempel oder null bei ungültigem Wert.
     */
    private function formatTime(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        try {
            return Carbon::parse($value)->setTimezone('Europe/Berlin')->format('d.m.Y H:i');
        } catch (InvalidFormatException) {
            return null;
        }
    }
}
