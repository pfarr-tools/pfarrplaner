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

namespace Tests\Architecture;

use App\Actions\City\CreateCity;
use App\Actions\City\DeleteCity;
use App\Actions\City\UpdateCity;
use App\Architecture\ModuleRegistry;
use App\Contracts\City\CreatesCities;
use App\Contracts\City\DeletesCities;
use App\Contracts\City\UpdatesCities;
use App\Http\Controllers\Api\CityController as ApiCityController;
use App\Http\Controllers\CityController;
use App\Models\AbstractModel;
use App\Models\Places\City;
use FilesystemIterator;
use Illuminate\Support\Facades\Route;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;
use Tests\TestCase;

/**
 * Sichert die explizite Modulregistrierung und die Pilotmigration der Gemeinde ab.
 */
class ModuleRegistryTest extends TestCase
{
    public function test_city_pilot_resolves_controllers_actions_contracts_and_views_explicitly(): void
    {
        $registry = app(ModuleRegistry::class);
        $definition = $registry->forModel(City::class);
        self::assertNotNull($definition);
        self::assertSame('city', $definition->key);
        self::assertSame(CityController::class, $definition->webController);
        self::assertSame(ApiCityController::class, $definition->apiController);
        self::assertSame(CreatesCities::class, $definition->contract('create'));
        self::assertSame(UpdatesCities::class, $definition->contract('update'));
        self::assertSame(DeletesCities::class, $definition->contract('delete'));
        self::assertSame(CreateCity::class, $definition->action('create'));
        self::assertSame(UpdateCity::class, $definition->action('update'));
        self::assertSame(DeleteCity::class, $definition->action('delete'));
        self::assertSame('Admin/City/Index', $definition->vuePaths['index'] ?? null);
        self::assertSame('Admin/City/Editor', $definition->vuePaths['editor'] ?? null);
        self::assertSame('Kirchengemeinden', $definition->admin['title'] ?? null);

        self::assertSame(CityController::class, City::controllerClass());
        self::assertSame(ApiCityController::class, City::apiControllerClass());
        self::assertSame(UpdatesCities::class, City::getContractName('update'));
        self::assertSame('Admin/City/Editor', City::getVuePath('editor'));
        self::assertInstanceOf(UpdateCity::class, app(City::getContractName('update')));
    }

    public function test_registry_contains_every_concrete_abstract_model(): void
    {
        $registered = app(ModuleRegistry::class)->modelClasses();
        $models = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(app_path('Models'), FilesystemIterator::SKIP_DOTS),
        );
        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), '/Abstract')) {
                continue;
            }
            $relative = str_replace([app_path('Models').'/', '.php', '/'], ['', '', '\\'], $file->getPathname());
            $class = 'App\\Models\\'.$relative;
            if (! class_exists($class)) {
                continue;
            }
            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract() || ! $reflection->isSubclassOf(AbstractModel::class)) {
                continue;
            }
            $models[] = $class;
        }
        sort($models);
        $registeredSorted = $registered;
        sort($registeredSorted);
        self::assertSame($models, $registeredSorted);
    }

    public function test_registry_bindings_point_to_existing_interface_action_pairs(): void
    {
        foreach (app(ModuleRegistry::class)->all() as $definition) {
            if ($definition->webController !== null) {
                self::assertTrue(class_exists($definition->webController), $definition->key.' web controller missing');
            }
            if ($definition->apiController !== null) {
                self::assertTrue(class_exists($definition->apiController), $definition->key.' api controller missing');
            }
            foreach ($definition->contracts as $verb => $contract) {
                self::assertTrue(interface_exists($contract), $definition->key.' contract missing: '.$verb);
                $action = $definition->action($verb);
                self::assertNotNull($action, $definition->key.' action missing: '.$verb);
                self::assertTrue(class_exists($action), $definition->key.' action class missing: '.$action);
                self::assertTrue(is_subclass_of($action, $contract), $definition->key.' action does not implement contract: '.$verb);
            }
        }
    }

    public function test_explicit_registration_registers_web_and_api_routes(): void
    {
        self::assertTrue(Route::has('admin.cities.index'));
        self::assertTrue(Route::has('admin.city.update'));
        self::assertTrue(Route::has('api.cities.index'));
        self::assertTrue(Route::has('api.city.update'));
    }
}
