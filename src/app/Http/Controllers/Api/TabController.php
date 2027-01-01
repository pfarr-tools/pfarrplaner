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

namespace App\Http\Controllers\Api;

use App\HomeScreen\Tabs\HomeScreenTabFactory;
use App\Http\Controllers\Controller;
use App\Models\People\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

/**
 * API-Controller für die Reiter des Startbildschirms.
 *
 * Liefert Inhalte und Einträge eines einzelnen konfigurierten Reiters für den
 * angemeldeten Benutzer; die Reiterkonfiguration stammt aus dessen Einstellungen.
 * Ein Tab-Schlüssel besteht aus dem Reitertyp und einem angehängten Index
 * (beispielsweise „predicantServices1“). Weicht der Schlüssel von der
 * gespeicherten Konfiguration ab, antworten beide Endpunkte mit einem leeren
 * Reiter beziehungsweise dem Zähler 0. Fehler beim Aufbau eines tatsächlich
 * konfigurierten Reiters bleiben sichtbar, weil sie weiterhin propagieren.
 */
class TabController extends Controller
{
    /**
     * Erfordert ein Sanctum- bzw. Legacy-API-Token für alle Endpunkte.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth:sanctum,api');
    }

    /**
     * Liefert die Daten eines einzelnen Startbildschirm-Reiters.
     *
     * Ist der angeforderte Reiter nicht oder nicht mehr in der Konfiguration
     * vorhanden, wird ein leerer, nicht gefüllter Reiter zurückgegeben. Damit
     * bleiben veraltete oder lückenhafte Einstellungen ohne PHP-Warnung
     * bedienbar; echte Fehler eines vorhandenen Reiters werden nicht gefangen.
     *
     * @param  string  $tab  Tab-Schlüssel aus dem Frontend.
     * @return JsonResponse|JsonResource Reiterdaten oder leerer Reiter.
     */
    #[OA\Get(
        path: '/tab/{tab}',
        operationId: 'homeScreenTab',
        summary: 'Load a configured home screen tab',
        tags: ['Tab'],
        security: [['sanctumBearer' => []], ['legacyApiToken' => []]],
        parameters: [new OA\Parameter(name: 'tab', in: 'path', required: true, schema: new OA\Schema(type: 'string'))],
        responses: [
            new OA\Response(response: 200, description: 'Tab data', content: new OA\JsonContent(ref: '#/components/schemas/HomeScreenTabResponse')),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function tab($tab)
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $resolved = $this->resolveTabDefinition($tab, $user->getSetting('homeScreenTabsConfig'));
        if ($resolved === null) {
            return response()->json(['data' => $this->emptyTabData($tab)]);
        }

        $tabInstance = HomeScreenTabFactory::getOne($resolved['definition'], $resolved['index']);

        return $tabInstance instanceof JsonResource ? $tabInstance : response()->json(['data' => $tabInstance]);
    }

    /**
     * Liefert die Anzahl der Einträge eines einzelnen Startbildschirm-Reiters.
     *
     * Für einen nicht mehr auflösbaren Reiter wird der Zähler 0 zurückgegeben,
     * damit die Startseite keine verwaisten Zähler anzeigt.
     *
     * @param  string  $tab  Tab-Schlüssel aus dem Frontend.
     * @return JsonResponse Angeforderter Schlüssel und Einträgezahl.
     */
    #[OA\Get(
        path: '/tab/{tab}/count',
        operationId: 'homeScreenTabCount',
        summary: 'Load the entry count of a home screen tab',
        tags: ['Tab'],
        security: [['sanctumBearer' => []], ['legacyApiToken' => []]],
        parameters: [new OA\Parameter(name: 'tab', in: 'path', required: true, schema: new OA\Schema(type: 'string'))],
        responses: [
            new OA\Response(response: 200, description: 'Tab entry count', content: new OA\JsonContent(ref: '#/components/schemas/HomeScreenTabCountResponse')),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function tabCount($tab)
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $resolved = $this->resolveTabDefinition($tab, $user->getSetting('homeScreenTabsConfig'));
        if ($resolved === null) {
            return response()->json(['key' => $tab, 'count' => 0]);
        }

        return response()->json([
            'key' => $tab,
            'count' => HomeScreenTabFactory::getCount($resolved['definition'], $resolved['index']),
        ]);
    }

    /**
     * Ermittelt die zum Tab-Schlüssel passende gespeicherte Reiterdefinition.
     *
     * Der Schlüssel besteht aus einem Reitertyp und einem angehängten Index;
     * rein numerische Schlüssel werden für alte API-Klienten ohne Typprüfung
     * akzeptiert. Die Auflösung gelingt nur, wenn die Konfiguration an diesem
     * Index einen Reiter desselben Typs enthält. Damit werden fehlende, leere,
     * lückenhafte und überarbeitete Konfigurationen erkannt, bevor die Factory
     * auf einen nicht vorhandenen Array-Eintrag zugreift.
     *
     * @param  string  $tab  Angeforderter Tab-Schlüssel.
     * @param  mixed  $setting  Rohwert der Einstellung homeScreenTabsConfig.
     * @return array{definition: array<string, mixed>, index: int}|null Reiterdefinition und Index oder null.
     */
    private function resolveTabDefinition(string $tab, mixed $setting): ?array
    {
        if (preg_match('/^(?<type>[a-zA-Z]*)(?<index>[0-9]+)$/D', $tab, $matches) !== 1) {
            return null;
        }
        if (! is_array($setting) || ! isset($setting['tabs']) || ! is_array($setting['tabs'])) {
            return null;
        }

        $index = (int) $matches['index'];
        if (! array_key_exists($index, $setting['tabs'])) {
            return null;
        }

        $definition = $setting['tabs'][$index];
        if (! is_array($definition)
            || ! isset($definition['type'])
            || ! is_string($definition['type'])
            || ($matches['type'] !== '' && $definition['type'] !== $matches['type'])
        ) {
            return null;
        }
        /** @var array<string, mixed> $tabDefinition */
        $tabDefinition = $definition;

        return ['definition' => $tabDefinition, 'index' => $index];
    }

    /**
     * Baut die Antwort für einen nicht mehr auflösbaren Reiter.
     *
     * Die leeren Daten entsprechen dem Vertrag der Reiter-API und erlauben dem
     * Frontend, den Reiter als geladen, aber ohne Inhalt darzustellen.
     *
     * @param  string  $tab  Angeforderter Tab-Schlüssel.
     * @return array<string, mixed> Reiterdaten ohne Inhalt.
     */
    private function emptyTabData(string $tab): array
    {
        return [
            'key' => $tab,
            'filled' => false,
            'count' => 0,
            'config' => [],
        ];
    }
}
