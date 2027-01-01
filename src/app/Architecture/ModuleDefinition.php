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

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Explizite Beschreibung eines CRUD-Moduls.
 *
 * Die Definition enthält sämtliche Metadaten eines Moduls deklarativ:
 * Modell, Controller, Verträge, Aktionen, Ereignisse, Routen, Inertia-Seiten,
 * Verwaltungsnavigation, Schlüssel, Beziehungen, Validierungsregeln und das
 * Verhalten des leeren Editor-Modells. Es gibt keine Ableitung aus Klassennamen
 * oder Konventionen.
 */
final readonly class ModuleDefinition
{
    /**
     * @param  string  $key  Stabiler Modulschlüssel.
     * @param  class-string<Model>  $modelClass  Modellklasse des Moduls.
     * @param  string|null  $webController  Web-Controller-Klasse.
     * @param  string|null  $apiController  API-Controller-Klasse.
     * @param  array<string, class-string>  $contracts  Verträge nach Verb.
     * @param  array<string, class-string>  $actions  Konkrete Aktionen nach Verb.
     * @param  array<string, class-string>  $events  Ereignisklassen nach Verb.
     * @param  array<string, array<string, array{methods: list<string>, uri: string, action: string}>>  $routes  Explizite Routen nach Gruppe und Routenname.
     * @param  array<string, string>  $vuePaths  Inertia-Seiten nach Seitentyp.
     * @param  array{title: string, group: string, icon: string, route: string, ability: string}|null  $admin  Optionale Verwaltungsnavigation.
     * @param  string  $singularKey  Singularschlüssel für Routen und Props.
     * @param  string  $pluralKey  Pluralschlüssel für Listen.
     * @param  string  $propKey  Prop-Schlüssel für das Editor-Modell.
     * @param  string  $inputKey  Eingabeschlüssel für Modell-IDs im Request.
     * @param  string  $routeKey  Attributname für Routenbindungen.
     * @param  list<string>  $relationsIndex  Beziehungen für die Listenansicht.
     * @param  list<string>  $relationsEditor  Beziehungen für die Bearbeitungsansicht.
     * @param  array<string, mixed>  $validationRules  Validierungsregeln des Moduls.
     * @param  array<string, mixed>  $emptyModelDefaults  Standardwerte eines leeren Editor-Modells.
     * @param  array<string, class-string>  $emptyModelRelations  Leere Beziehungen des Editor-Modells mit Collection-Klasse.
     * @param  bool  $emptyModelIncludeName  Ob das leere Modell einen leeren Namen erhält.
     */
    public function __construct(
        public string $key,
        public string $modelClass,
        public ?string $webController,
        public ?string $apiController,
        public array $contracts,
        public array $actions,
        public array $events,
        public array $routes,
        public array $vuePaths,
        public ?array $admin,
        public string $singularKey,
        public string $pluralKey,
        public string $propKey,
        public string $inputKey,
        public string $routeKey,
        public array $relationsIndex,
        public array $relationsEditor,
        public array $validationRules,
        public array $emptyModelDefaults,
        public array $emptyModelRelations,
        public bool $emptyModelIncludeName,
    ) {}

    /**
     * Liefert den Vertrag für ein Verb, sofern registriert.
     *
     * @return class-string|null
     */
    public function contract(string $verb): ?string
    {
        return $this->contracts[$verb] ?? null;
    }

    /**
     * Liefert die konkrete Aktion für ein Verb, sofern registriert.
     *
     * @return class-string|null
     */
    public function action(string $verb): ?string
    {
        return $this->actions[$verb] ?? null;
    }

    /**
     * Liefert die Ereignisklasse für ein Verb, sofern registriert.
     *
     * @return class-string|null
     */
    public function event(string $verb): ?string
    {
        return $this->events[$verb] ?? null;
    }

    /**
     * Liefert die explizite Inertia-Seite für einen Seitentyp.
     */
    public function vuePath(string $page): ?string
    {
        return $this->vuePaths[$page] ?? null;
    }

    /**
     * Liefert die Routendefinitionen einer Gruppe.
     *
     * @param  string  $group  Routengruppe, zum Beispiel `web` oder `api`.
     * @return array<string, array{methods: list<string>, uri: string, action: string}>
     */
    public function routeDefinitions(string $group): array
    {
        return $this->routes[$group] ?? [];
    }

    /**
     * Liefert die explizite Inertia-Seite für einen Seitentyp oder bricht bei fehlender Deklaration ab.
     *
     * @throws InvalidArgumentException Wenn der Seitentyp nicht deklariert ist.
     */
    public function requireVuePath(string $page): string
    {
        return $this->vuePath($page)
            ?? throw new InvalidArgumentException(
                'Modul '.$this->key.' deklariert keine Inertia-Seite für '.$page.'.'
            );
    }

    /**
     * Liefert den expliziten Routennamen für eine Gruppe und eine Aktion, sofern deklariert.
     */
    public function routeNameOrNull(string $group, string $action): ?string
    {
        foreach ($this->routeDefinitions($group) as $name => $route) {
            if ($route['action'] === $action) {
                return $name;
            }
        }

        return null;
    }

    /**
     * Liefert den expliziten Routennamen für eine Gruppe und eine Aktion.
     *
     * @throws InvalidArgumentException Wenn für die Aktion keine Route deklariert ist.
     */
    public function routeName(string $group, string $action): string
    {
        return $this->routeNameOrNull($group, $action)
            ?? throw new InvalidArgumentException(
                'Modul '.$this->key.' deklariert keine '.$group.'-Route für die Aktion '.$action.'.'
            );
    }

    /**
     * Liefert die Validierungsregeln des Moduls.
     *
     * @return array<string, mixed>
     */
    public function validationRules(): array
    {
        return $this->validationRules;
    }
}
