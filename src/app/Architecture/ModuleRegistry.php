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
use InvalidArgumentException;

/**
 * Lädt die explizite Modulregistrierung aus der Konfiguration.
 *
 * Der Registry ersetzt das Scannen von `app/Models` sowie die Ableitung von
 * Controllern, Verträgen, Aktionen und Vue-Pfaden aus Modellnamen. Bestehende
 * Modelle bleiben kompatibel, indem ihre statischen Fallback-Methoden den
 * Registry-Eintrag zuerst verwenden.
 */
class ModuleRegistry
{
    /** @var array<string, ModuleDefinition> Module nach Schlüssel. */
    private array $modules = [];

    /** @var array<class-string, ModuleDefinition> Module nach Modellklasse. */
    private array $byModel = [];

    /**
     * Lädt die in `config/modules.php` deklarierten Module.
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
                continue;
            }
            $modelClass = $raw['model'] ?? null;
            if (! is_string($modelClass) || ! class_exists($modelClass)) {
                throw new InvalidArgumentException('Ungültiges Modell für Modul '.$key.'.');
            }
            /** @var class-string $modelClass */
            $definition = new ModuleDefinition(
                key: $key,
                modelClass: $modelClass,
                webController: $this->stringOrNull($raw['web_controller'] ?? null),
                apiController: $this->stringOrNull($raw['api_controller'] ?? null),
                contracts: $this->classMap(is_array($raw['contracts'] ?? null) ? $raw['contracts'] : [], $key, 'contracts'),
                actions: $this->classMap(is_array($raw['actions'] ?? null) ? $raw['actions'] : [], $key, 'actions'),
                vuePaths: $this->stringMap(is_array($raw['vue'] ?? null) ? $raw['vue'] : []),
                admin: $this->adminMap($raw['admin'] ?? null),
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
     * Liefert die Definition für ein Modell.
     */
    public function forModel(string $modelClass): ?ModuleDefinition
    {
        return $this->byModel[$modelClass] ?? null;
    }

    /**
     * Liefert alle registrierten Modellklassen.
     *
     * @return list<class-string>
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
     * Liefert die Aktionsklasse eines Moduls für ein Verb.
     */
    public function actionFor(string $modelClass, string $verb): ?string
    {
        return $this->forModel($modelClass)?->action($verb);
    }

    /**
     * Bindet alle explizit deklarierten Verträge an ihre Aktionsklassen.
     */
    public function registerContracts(Application $app): void
    {
        foreach ($this->modules as $definition) {
            foreach ($definition->contracts as $verb => $contract) {
                $action = $definition->action($verb);
                if ($action !== null && interface_exists($contract) && class_exists($action)) {
                    $app->bind($contract, $action);
                }
            }
        }
    }

    /**
     * Registriert die Web-Routen aller explizit gelisteten Modelle.
     */
    public function registerWebRoutes(): void
    {
        foreach ($this->modelClasses() as $modelClass) {
            if (method_exists($modelClass, 'registerRoutes')) {
                $modelClass::registerRoutes();
            }
        }
    }

    /**
     * Registriert die API-Routen aller explizit gelisteten Modelle.
     */
    public function registerApiRoutes(): void
    {
        foreach ($this->modelClasses() as $modelClass) {
            if (method_exists($modelClass, 'registerApiRoutes')) {
                $modelClass::registerApiRoutes();
            }
        }
    }

    /**
     * Liefert die explizite Vue-Seite eines Moduls.
     */
    public function vuePathFor(string $modelClass, string $page): ?string
    {
        return $this->forModel($modelClass)?->vuePaths[$page] ?? null;
    }

    /**
     * Liefert die expliziten Verwaltungsmetadaten eines Moduls.
     *
     * @return array{title: string, group: string, icon: string}|null
     */
    public function adminFor(string $modelClass): ?array
    {
        return $this->forModel($modelClass)?->admin;
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return array<string, class-string>
     */
    private function classMap(array $raw, string $moduleKey, string $kind): array
    {
        $result = [];
        foreach ($raw as $verb => $class) {
            if (! is_string($verb) || ! is_string($class) || (! class_exists($class) && ! interface_exists($class))) {
                throw new InvalidArgumentException('Ungültige '.$kind.'-Deklaration für Modul '.$moduleKey.'.');
            }
            /** @var class-string $class */
            $result[$verb] = $class;
        }

        return $result;
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return array<string, string>
     */
    private function stringMap(array $raw): array
    {
        $result = [];
        foreach ($raw as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * @return array{title: string, group: string, icon: string}|null
     */
    private function adminMap(mixed $raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }
        $title = $raw['title'] ?? '';
        $group = $raw['group'] ?? '';
        $icon = $raw['icon'] ?? '';
        if (! is_string($title) || ! is_string($group) || ! is_string($icon)) {
            return null;
        }

        return ['title' => $title, 'group' => $group, 'icon' => $icon];
    }

    /**
     * Liefert einen nichtleeren String oder null.
     */
    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
