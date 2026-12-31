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

namespace App\Architecture;

/**
 * Explizite Beschreibung eines CRUD-Moduls.
 *
 * Die Definition nennt Modell, Controller, Verträge, Aktionen, Vue-Seiten und
 * optionale Verwaltungsmetadaten direkt. Damit müssen diese Klassen nicht mehr
 * zur Laufzeit aus Dateipfaden oder Namenskonventionen abgeleitet werden.
 */
final readonly class ModuleDefinition
{
    /**
     * @param  string  $key  Stabiler Modulschlüssel.
     * @param  class-string  $modelClass  Modellklasse des Moduls.
     * @param  string|null  $webController  Web-Controller-Klasse.
     * @param  string|null  $apiController  API-Controller-Klasse.
     * @param  array<string, class-string>  $contracts  Verträge nach Verb.
     * @param  array<string, class-string>  $actions  Konkrete Aktionen nach Verb.
     * @param  array<string, string>  $vuePaths  Inertia-Seiten nach Seitentyp.
     * @param  array{title: string, group: string, icon: string}|null  $admin  Optionale Verwaltungsmetadaten.
     */
    public function __construct(
        public string $key,
        public string $modelClass,
        public ?string $webController = null,
        public ?string $apiController = null,
        public array $contracts = [],
        public array $actions = [],
        public array $vuePaths = [],
        public ?array $admin = null,
    ) {}

    /**
     * Liefert den Vertrag für ein Verb, sofern registriert.
     */
    public function contract(string $verb): ?string
    {
        return $this->contracts[$verb] ?? null;
    }

    /**
     * Liefert die konkrete Aktion für ein Verb, sofern registriert.
     */
    public function action(string $verb): ?string
    {
        return $this->actions[$verb] ?? null;
    }
}
