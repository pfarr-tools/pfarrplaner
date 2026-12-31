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
 */

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\App;
use Throwable;

/**
 * Liefert Build- und Versionsinformationen der Anwendung.
 *
 * Unveränderliche Build-Metadaten (Version, Commit, Releasedatum,
 * Versionsschema) werden im Produktionsimage als Umgebungsvariablen
 * mitgeliefert und getrennt von der Laufzeitumgebung ausgegeben. Ohne
 * Build-Metadaten werden Entwicklungswerte aus package.json und dem
 * Dateidatum verwendet.
 */
class PackageService
{
    /**
     * Liefert allgemeine Informationen zur Anwendung.
     *
     * @return array<string, mixed> Paketdaten, Build-Datum, Version und Laufzeitumgebung
     */
    public static function info(): array
    {
        $packageFile = base_path('package.json');
        $packageInfo = [];
        if (is_file($packageFile)) {
            $decoded = json_decode((string) file_get_contents($packageFile), true);
            if (is_array($decoded)) {
                $packageInfo = $decoded;
            }
        }

        $envVersion = Env::get('PFARRPLANER_VERSION');
        $packageVersion = $packageInfo['version'] ?? null;
        $version = is_string($envVersion) && $envVersion !== ''
            ? $envVersion
            : (is_string($packageVersion) && $packageVersion !== '' ? $packageVersion : '0.0.0');
        $version = ltrim($version, 'v');

        $envCommit = Env::get('PFARRPLANER_COMMIT');
        $commit = is_string($envCommit) && $envCommit !== ''
            ? $envCommit
            : (new UpdateService)->currentCommit();

        $envDate = Env::get('PFARRPLANER_RELEASE_DATE');
        $date = null;
        if (is_string($envDate) && $envDate !== '') {
            try {
                $date = Carbon::parse($envDate)->setTimezone('Europe/Berlin');
            } catch (Throwable) {
                $date = null;
            }
        }
        if ($date === null) {
            $packageMtime = is_file($packageFile) ? (int) filemtime($packageFile) : time();
            $date = Carbon::createFromTimestamp($packageMtime)->setTimezone('Europe/Berlin');
        }

        $envSchema = Env::get('PFARRPLANER_VERSION_SCHEME');
        $schema = is_string($envSchema) && $envSchema !== ''
            ? $envSchema
            : (preg_match('/^\d{4}\./', $version) === 1 ? 'calver' : 'semver');

        $package = [
            'info' => $packageInfo,
            'version' => $version,
            'commit' => $commit,
            'releaseDate' => $date,
            'versionScheme' => $schema,
            'date' => $date,
            'env' => App::environment(),
            'runtimeEnvironment' => App::environment(),
        ];
        $package['buildDateString'] = $date->isoFormat('dddd, DD. MMMM YYYY HH:mm');
        $package['buildVersion'] = $version;
        $package['versionString'] = $version.', '.$package['buildDateString'];

        return $package;
    }
}
