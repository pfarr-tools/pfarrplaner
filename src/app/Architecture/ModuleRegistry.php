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

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use LogicException;

/**
 * Lädt die explizite Modulregistrierung aus der Konfiguration.
 *
 * Der Registry ersetzt das Scannen von `app/Models` sowie jede Ableitung von
 * Controllern, Verträgen, Aktionen, Routen, Vue-Pfaden, Verwaltungsmetadaten,
 * Validierungsregeln oder Editor-Standardwerten aus Modell- oder
 * Klassennamen. Neue Module werden ausschließlich in
 * `config/model_modules.php` deklariert.
 */
class ModuleRegistry
{
    /** @var array<string, ModuleDefinition> Module nach Schlüssel. */
    private array $modules = [];

    /** @var array<class-string, ModuleDefinition> Module nach Modellklasse. */
    private array $byModel = [];

    /**
     * Lädt die in `config/model_modules.php` deklarierten Module.
     */
    public function __construct()
    {
        /** @var array<string, mixed> $config */
        $config = config('model_modules', []);
        if (! is_array($config)) {
            $config = [];
        }

        foreach ($config as $key => $raw) {
            if (! is_string($key) || ! is_array($raw)) {
                throw new InvalidArgumentException('Ungültiger Moduleintrag für Modul '.$key.'.');
            }
            /** @var array<string, mixed> $raw */
            $modelClass = $raw['model'] ?? null;
            if (! is_string($modelClass) || ! class_exists($modelClass)) {
                throw new InvalidArgumentException('Ungültiges Modell für Modul '.$key.'.');
            }
            if (! is_subclass_of($modelClass, Model::class)) {
                throw new InvalidArgumentException('Modell für Modul '.$key.' ist kein Eloquent-Modell.');
            }
            /** @var class-string<Model> $modelClass */
            $keys = $this->arrayValue($raw, 'keys', $key);
            $relations = $this->arrayValue($raw, 'relations', $key);
            $emptyModel = $this->arrayValue($raw, 'empty_model', $key);
            $definition = new ModuleDefinition(
                key: $key,
                modelClass: $modelClass,
                webController: $this->classOrNull($raw['web_controller'] ?? null, $key, 'web_controller'),
                apiController: $this->classOrNull($raw['api_controller'] ?? null, $key, 'api_controller'),
                contracts: $this->classMap($this->arrayValue($raw, 'contracts', $key), $key, 'contracts', true),
                actions: $this->classMap($this->arrayValue($raw, 'actions', $key), $key, 'actions'),
                events: $this->classMap($this->arrayValue($raw, 'events', $key), $key, 'events'),
                routes: $this->routeMap($this->arrayValue($raw, 'routes', $key), $key),
                vuePaths: $this->stringMap($this->arrayValue($raw, 'vue', $key), $key, 'vue'),
                admin: $this->adminMap($raw['admin'] ?? null, $key),
                singularKey: $this->requiredString($keys, 'singular', $key),
                pluralKey: $this->requiredString($keys, 'plural', $key),
                propKey: $this->requiredString($keys, 'prop', $key),
                inputKey: $this->requiredString($keys, 'input', $key),
                routeKey: $this->requiredString($keys, 'route', $key),
                relationsIndex: $this->stringList($this->arrayValue($relations, 'index', $key, 'relations.index'), $key, 'relations.index'),
                relationsEditor: $this->stringList($this->arrayValue($relations, 'editor', $key, 'relations.editor'), $key, 'relations.editor'),
                validationRules: $this->arrayValue($raw, 'validation_rules', $key),
                emptyModelDefaults: $this->arrayValue($emptyModel, 'defaults', $key, 'empty_model.defaults'),
                emptyModelRelations: $this->collectionMap(
                    $this->arrayValue($emptyModel, 'relations', $key, 'empty_model.relations'),
                    $key,
                ),
                emptyModelIncludeName: $this->boolValue($emptyModel, 'include_name', $key),
            );
            $this->modules[$key] = $definition;
            $this->byModel[$modelClass] = $definition;
        }
    }

    /**
     * Liefert alle explizit registrierten Module.
     *
     * @return array<string, ModuleDefinition>
     */
    public function all(): array
    {
        return $this->modules;
    }

    /**
     * Liefert die Definition für ein Modell, sofern registriert.
     */
    public function forModel(string $modelClass): ?ModuleDefinition
    {
        return $this->byModel[$modelClass] ?? null;
    }

    /**
     * Liefert die Definition für ein Modell und bricht bei fehlender Registrierung ab.
     *
     * @throws InvalidArgumentException Wenn das Modell nicht explizit registriert ist.
     */
    public function definitionFor(string $modelClass): ModuleDefinition
    {
        return $this->byModel[$modelClass]
            ?? throw new InvalidArgumentException('Modell '.$modelClass.' ist nicht im Modulregister registriert.');
    }

    /**
     * Liefert alle registrierten Modellklassen.
     *
     * @return list<class-string<Model>>
     */
    public function modelClasses(): array
    {
        return array_values(array_map(
            static fn (ModuleDefinition $definition): string => $definition->modelClass,
            $this->byModel,
        ));
    }

    /**
     * Liefert den Vertrag eines Moduls für ein Verb.
     */
    public function contractFor(string $modelClass, string $verb): ?string
    {
        return $this->forModel($modelClass)?->contract($verb);
    }

    /**
     * Liefert den Vertrag eines Moduls für ein Verb und bricht bei fehlender Deklaration ab.
     *
     * @throws InvalidArgumentException Wenn der Vertrag nicht deklariert ist.
     */
    public function requireContractFor(string $modelClass, string $verb): string
    {
        return $this->definitionFor($modelClass)->contract($verb)
            ?? throw new InvalidArgumentException(
                'Modell '.$modelClass.' deklariert keinen Vertrag für '.$verb.'.'
            );
    }

    /**
     * Liefert die Aktionsklasse eines Moduls für ein Verb.
     */
    public function actionFor(string $modelClass, string $verb): ?string
    {
        return $this->forModel($modelClass)?->action($verb);
    }

    /**
     * Liefert die Ereignisklasse eines Moduls für ein Verb.
     */
    public function eventFor(string $modelClass, string $verb): ?string
    {
        return $this->forModel($modelClass)?->event($verb);
    }

    /**
     * Bindet alle explizit deklarierten Verträge an ihre Aktionsklassen.
     */
    public function registerContracts(Application $app): void
    {
        foreach ($this->modules as $definition) {
            foreach ($definition->contracts as $verb => $contract) {
                $action = $definition->action($verb);
                if ($action === null) {
                    throw new InvalidArgumentException(
                        'Modul '.$definition->key.' deklariert einen Vertrag für '.$verb.' ohne Aktion.'
                    );
                }
                $app->bind($contract, $action);
            }
        }
    }

    /**
     * Registriert die explizit deklarierten Web-Routen aller Module.
     */
    public function registerWebRoutes(): void
    {
        $this->registerRoutes('web', 'auth');
    }

    /**
     * Registriert die explizit deklarierten API-Routen aller Module.
     */
    public function registerApiRoutes(): void
    {
        $this->registerRoutes('api', 'auth:sanctum,api');
    }

    /**
     * Liefert die explizite Vue-Seite eines Moduls.
     */
    public function vuePathFor(string $modelClass, string $page): ?string
    {
        return $this->forModel($modelClass)?->vuePath($page);
    }

    /**
     * Liefert die expliziten Verwaltungsmetadaten eines Moduls.
     *
     * @return array{title: string, group: string, icon: string, route: string, ability: string}|null
     */
    public function adminFor(string $modelClass): ?array
    {
        return $this->forModel($modelClass)?->admin;
    }

    /**
     * Liefert die Validierungsregeln eines Moduls.
     *
     * @return array<string, mixed>
     */
    public function validationRulesFor(string $modelClass): array
    {
        return $this->definitionFor($modelClass)->validationRules;
    }

    /**
     * Liefert die Beziehungen für die Listenansicht eines Moduls.
     *
     * @return list<string>
     */
    public function relationsForIndex(string $modelClass): array
    {
        return $this->definitionFor($modelClass)->relationsIndex;
    }

    /**
     * Liefert die Beziehungen für die Bearbeitungsansicht eines Moduls.
     *
     * @return list<string>
     */
    public function relationsForEditor(string $modelClass): array
    {
        return $this->definitionFor($modelClass)->relationsEditor;
    }

    /**
     * Liefert die Standardwerte eines leeren Editor-Modells.
     *
     * @return array<string, mixed>
     */
    public function emptyDefaultsFor(string $modelClass): array
    {
        return $this->definitionFor($modelClass)->emptyModelDefaults;
    }

    /**
     * Erzeugt ein leeres Editor-Modell ausschließlich aus der expliziten Definition.
     */
    public function newEmptyModel(string $modelClass): Model
    {
        $definition = $this->definitionFor($modelClass);
        /** @var Model $model */
        $model = new $modelClass;
        $data = array_merge(
            array_fill_keys($model->getFillable(), null),
            $definition->emptyModelDefaults,
        );
        if ($definition->emptyModelIncludeName && array_key_exists('name', $data)) {
            $data['name'] = '';
        }
        $model->fill($data);
        foreach ($definition->emptyModelRelations as $relation => $collectionClass) {
            $model->setRelation($relation, new $collectionClass);
        }

        return $model;
    }

    /**
     * Liefert den expliziten Routennamen eines Moduls für Gruppe und Aktion.
     *
     * @throws InvalidArgumentException Wenn Modul, Route oder Aktion fehlen.
     */
    public function routeNameFor(string $modelClass, string $group, string $action): string
    {
        return $this->definitionFor($modelClass)->routeName($group, $action);
    }

    /**
     * Registriert eine Routengruppe aus den expliziten Definitionen.
     *
     * @throws LogicException Wenn Controller oder Aktion einer Route fehlen.
     */
    private function registerRoutes(string $group, string $middleware): void
    {
        foreach ($this->modules as $definition) {
            $routes = $definition->routeDefinitions($group);
            if ($routes === []) {
                continue;
            }
            $controller = $group === 'web' ? $definition->webController : $definition->apiController;
            if ($controller === null || ! class_exists($controller)) {
                throw new InvalidArgumentException(
                    'Modul '.$definition->key.' deklariert '.$group.'-Routen ohne gültigen Controller.'
                );
            }
            foreach ($routes as $name => $route) {
                if (! method_exists($controller, $route['action'])) {
                    throw new LogicException(
                        'Controller '.$controller.' besitzt keine Methode '.$route['action']
                        .' für Modul '.$definition->key.' in Gruppe '.$group.'.'
                    );
                }
                if ($name === '') {
                    throw new InvalidArgumentException('Route für Modul '.$definition->key.' hat keinen Namen.');
                }
            }
            Route::middleware([$middleware])->group(function () use ($controller, $routes): void {
                $this->registerRouteDefinitions($controller, $routes);
            });
        }
    }

    /**
     * Registriert die vorab validierten Routen einer Modulgruppe.
     *
     * @param  class-string  $controller  Zuständiger Controller.
     * @param  array<string, array{methods: list<string>, uri: string, action: string}>  $routes  Explizite Routen.
     */
    private function registerRouteDefinitions(string $controller, array $routes): void
    {
        foreach ($routes as $name => $route) {
            Route::match($route['methods'], $route['uri'], [$controller, $route['action']])
                ->name($name);
        }
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, class-string>
     */
    private function classMap(array $raw, string $moduleKey, string $kind, bool $interfaces = false): array
    {
        $result = [];
        foreach ($raw as $verb => $class) {
            if (! is_string($verb) || ! is_string($class)) {
                throw new InvalidArgumentException('Ungültige '.$kind.'-Deklaration für Modul '.$moduleKey.'.');
            }
            $valid = $interfaces
                ? interface_exists($class)
                : class_exists($class);
            if (! $valid) {
                throw new InvalidArgumentException('Ungültige '.$kind.'-Klasse für Modul '.$moduleKey.'.');
            }
            /** @var class-string $class */
            $result[$verb] = $class;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, array<string, array{methods: list<string>, uri: string, action: string}>>
     */
    private function routeMap(array $raw, string $moduleKey): array
    {
        $result = [];
        foreach ($raw as $group => $routes) {
            if (! is_string($group) || ! is_array($routes)) {
                throw new InvalidArgumentException('Ungültige Routengruppe für Modul '.$moduleKey.'.');
            }
            $result[$group] = [];
            foreach ($routes as $name => $route) {
                if (! is_string($name) || ! is_array($route)) {
                    throw new InvalidArgumentException('Ungültige Routendeklaration für Modul '.$moduleKey.'.');
                }
                $methods = $route['methods'] ?? null;
                $uri = $route['uri'] ?? null;
                $action = $route['action'] ?? null;
                if (! is_array($methods) || ! is_string($uri) || ! is_string($action)) {
                    throw new InvalidArgumentException('Unvollständige Route '.$name.' für Modul '.$moduleKey.'.');
                }
                $methods = $this->stringList($methods, $moduleKey, 'routes.'.$group.'.'.$name.'.methods');
                $result[$group][$name] = [
                    'methods' => $methods,
                    'uri' => $uri,
                    'action' => $action,
                ];
            }
        }

        return $result;
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return array<string, string>
     */
    private function stringMap(array $raw, string $moduleKey, string $kind): array
    {
        $result = [];
        foreach ($raw as $key => $value) {
            if (! is_string($key) || ! is_string($value)) {
                throw new InvalidArgumentException('Ungültige '.$kind.'-Deklaration für Modul '.$moduleKey.'.');
            }
            $result[$key] = $value;
        }

        return $result;
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return list<string>
     */
    private function stringList(array $raw, string $moduleKey, string $kind): array
    {
        $result = [];
        foreach ($raw as $value) {
            if (! is_string($value)) {
                throw new InvalidArgumentException('Ungültige '.$kind.'-Liste für Modul '.$moduleKey.'.');
            }
            $result[] = $value;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, class-string<Collection<array-key, mixed>>>
     */
    private function collectionMap(array $raw, string $moduleKey): array
    {
        $result = [];
        foreach ($raw as $relation => $class) {
            if (! is_string($relation) || ! is_string($class) || ! class_exists($class)
                || ! is_a($class, Collection::class, true)) {
                throw new InvalidArgumentException('Ungültige Collection-Deklaration für Modul '.$moduleKey.'.');
            }
            /** @var class-string<Collection<array-key, mixed>> $class */
            $result[$relation] = $class;
        }

        return $result;
    }

    /**
     * @return array{title: string, group: string, icon: string, route: string, ability: string}|null
     */
    private function adminMap(mixed $raw, string $moduleKey): ?array
    {
        if ($raw === null) {
            return null;
        }
        if (! is_array($raw)) {
            throw new InvalidArgumentException('Ungültige Verwaltungsmetadaten für Modul '.$moduleKey.'.');
        }
        $title = $raw['title'] ?? null;
        $group = $raw['group'] ?? null;
        $icon = $raw['icon'] ?? null;
        $route = $raw['route'] ?? null;
        $ability = $raw['ability'] ?? null;
        if (! is_string($title) || ! is_string($group) || ! is_string($icon)
            || ! is_string($route) || ! is_string($ability)) {
            throw new InvalidArgumentException('Unvollständige Verwaltungsmetadaten für Modul '.$moduleKey.'.');
        }

        return [
            'title' => $title,
            'group' => $group,
            'icon' => $icon,
            'route' => $route,
            'ability' => $ability,
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function arrayValue(array $raw, string $key, string $moduleKey, ?string $path = null): array
    {
        $value = $raw[$key] ?? null;
        if (! is_array($value)) {
            $label = $path ?? $key;
            throw new InvalidArgumentException('Feld '.$label.' fehlt oder ist kein Array für Modul '.$moduleKey.'.');
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function requiredString(array $raw, string $key, string $moduleKey): string
    {
        $value = $raw[$key] ?? null;
        if (! is_string($value) || $value === '') {
            throw new InvalidArgumentException('Feld '.$key.' fehlt für Modul '.$moduleKey.'.');
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function boolValue(array $raw, string $key, string $moduleKey): bool
    {
        $value = $raw[$key] ?? null;
        if (! is_bool($value)) {
            throw new InvalidArgumentException('Feld '.$key.' fehlt für Modul '.$moduleKey.'.');
        }

        return $value;
    }

    /**
     * Liefert einen Klassennamen oder null für optionale Controller.
     */
    private function classOrNull(mixed $value, string $moduleKey, string $field): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value) || ! class_exists($value)) {
            throw new InvalidArgumentException('Ungültiger '.$field.' für Modul '.$moduleKey.'.');
        }

        /** @var class-string $value */
        return $value;
    }
}
