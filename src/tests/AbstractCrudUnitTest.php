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

namespace Tests;

use App\Architecture\ModuleRegistry;
use App\Http\Controllers\AbstractCRUDController;
use App\Http\Controllers\Api\AbstractApiCRUDController;
use App\Models\People\User;
use App\Services\RoleService;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;
use Tests\Traits\TestsClasses;

/**
 * Verb signatures shared by the contracted create, update and delete actions.
 *
 * The concrete action contracts narrow the model type to the model under test;
 * this interface captures only the behavior the generic unit tests rely on.
 */
interface ContractedModelAction
{
    /**
     * Create a model for the given user.
     *
     * @param  User  $user  User performing the creation.
     * @param  array<array-key, mixed>  $data  Attributes used to create the model.
     * @return Model Newly created model.
     */
    public function create(User $user, array $data): Model;

    /**
     * Update an existing model for the given user.
     *
     * @param  User  $user  User performing the update.
     * @param  Model  $model  Model to update.
     * @param  array<array-key, mixed>  $data  Attributes to apply.
     * @return Model Updated model.
     */
    public function update(User $user, Model $model, array $data): Model;

    /**
     * Delete an existing model for the given user.
     *
     * @param  User  $user  User performing the deletion.
     * @param  Model  $model  Model to delete.
     * @return bool Whether the deletion succeeded.
     */
    public function delete(User $user, Model $model): bool;
}

abstract class AbstractCrudUnitTest extends TestCase
{
    use RefreshDatabase;
    use TestsClasses;

    /** @var string Name of the model derived from the concrete test class. */
    protected $modelName;

    /** @var class-string<Model> Fully qualified model class exercised by the test. */
    protected $modelClass;

    /** @var User */
    protected $testUser = null;

    /**
     * Read a protected or private property of an object via reflection.
     *
     * @param  object  $object  Object whose property is read.
     * @param  string  $property  Name of the property to read.
     * @return mixed Current value of the property.
     */
    protected static function getProtectedProperty($object, $property)
    {
        $reflectedClass = new \ReflectionClass($object);
        $reflection = $reflectedClass->getProperty($property);
        $reflection->setAccessible(true);

        return $reflection->getValue($object);
    }

    /**
     * Test if model class exists, extends Eloquent Model and is explicitly registered.
     *
     * @return void
     */
    public function test_model_class_exists_and_is_registered()
    {
        $this->assertTrue(
            class_exists($this->modelClass),
            'Model class '.$this->modelClass.' does not exist.'
        );
        $this->assertTrue(
            is_subclass_of($this->modelClass, Model::class),
            'Model class '.$this->modelClass.' is not a descendant of '.Model::class,
        );
        $this->assertNotNull(
            app(ModuleRegistry::class)->forModel($this->modelClass),
            'Modell '.$this->modelClass.' ist nicht im Modulregister registriert.',
        );
    }

    /**
     * Test if the model table is present
     *
     * @return void
     */
    public function test_model_table_exists()
    {
        $model = (new $this->modelClass);
        $table = $model->getTable();
        $this->assertTrue(Schema::hasTable($table), 'Missing table '.$table);
    }

    /**
     * Test if columns from fillable are present
     *
     * @return void
     */
    public function test_columns_from_fillable_are_present()
    {
        $model = (new $this->modelClass);
        $table = $model->getTable();
        $fillable = $this->getProtectedProperty($model, 'fillable');
        $this->assertIsArray(
            $fillable,
            $this->modelClass.'::$fillable is not an array'
        );
        /** @var list<string> $fillable */
        foreach ($fillable as $column) {
            $this->assertTrue(
                Schema::hasColumn($table, $column),
                'Table '.$table.' is missing column '.$column
            );
        }
    }

    /**
     * test if controller is present and descendent of AbstractCRUDController
     *
     * @return void
     */
    public function test_controller_class_is_present_and_descendant()
    {
        $controller = app(ModuleRegistry::class)->definitionFor($this->modelClass)->webController;
        $this->assertNotNull($controller);
        $this->assertTrue(class_exists($controller));
        $this->assertTrue(
            is_subclass_of($controller, AbstractCRUDController::class),
            $controller.' is not a descendant of '.AbstractCRUDController::class
        );
    }

    /**
     * test if API controller is present and descendent of AbstractCRUDController
     *
     * @return void
     */
    public function test_api_controller_class_is_present_and_descendant()
    {
        $controller = app(ModuleRegistry::class)->definitionFor($this->modelClass)->apiController;
        $this->assertNotNull($controller);
        $this->assertTrue(class_exists($controller));
        $this->assertTrue(
            is_subclass_of($controller, AbstractApiCRUDController::class),
            $controller.' is not a descendant of '.AbstractApiCRUDController::class
        );
    }

    /**
     * Test if controller methods are present
     *
     * @return void
     */
    public function test_controller_methods_are_present()
    {
        $definition = app(ModuleRegistry::class)->definitionFor($this->modelClass);
        foreach (['web' => $definition->webController, 'api' => $definition->apiController] as $routeClass => $controllerClass) {
            if ($controllerClass === null) {
                continue;
            }
            foreach ($definition->routeDefinitions($routeClass) as $routeData) {
                $this->assertTrue(
                    method_exists($controllerClass, $routeData['action']),
                    'Controller method missing: '.$controllerClass.'::'.$routeData['action'].'()'
                );
            }
        }
    }

    /**
     * Test if all the defined routes for the model are present
     *
     * @return void
     */
    public function test_routes_are_present()
    {
        $definition = app(ModuleRegistry::class)->definitionFor($this->modelClass);
        foreach ($definition->routes as $routeClass => $routes) {
            foreach (array_keys($routes) as $routeKey) {
                $this->assertTrue(Route::has($routeKey), Str::ucfirst($routeClass).' route '.$routeKey.' is missing.');
            }
        }
    }

    /**
     * Test if the contract interfaces exist
     *
     * @return void
     */
    public function test_contracts_exists()
    {
        $definition = app(ModuleRegistry::class)->definitionFor($this->modelClass);
        foreach (['create', 'update', 'delete'] as $verb) {
            $contract = $definition->contract($verb);
            $this->assertNotNull($contract);
            $this->assertInterfaceExists($contract);
        }
    }

    /**
     * Test if the contract resolve to a concrete action
     *
     * @return void
     */
    public function test_contracts_resolve()
    {
        $definition = app(ModuleRegistry::class)->definitionFor($this->modelClass);
        foreach (['create', 'update', 'delete'] as $verb) {
            $contract = $definition->contract($verb);
            $actionClass = $definition->action($verb);
            $this->assertNotNull($contract);
            $this->assertNotNull($actionClass);
            $this->assertInstanceOf($actionClass, app($contract));
        }
    }

    /**
     * Test if factory can be instantiated
     *
     * @return void
     */
    public function test_factory_exists()
    {
        $factory = $this->factory();
        $this->assertIsObject($factory, 'Factory class does not exist');
        $this->assertIsA(
            Str::replace('App\\Models\\', 'Database\\Factories\\', $this->modelClass.'Factory'),
            $factory
        );
    }

    // test with contracted actions

    /**
     * Test if model can be created via action
     *
     * @return void
     */
    public function test_create_via_action()
    {
        Event::fake();

        $data = $this->factory()->raw();
        $definition = app(ModuleRegistry::class)->definitionFor($this->modelClass);
        $contract = $definition->contract('create');
        $this->assertNotNull($contract);
        $action = $this->contractedAction($contract);
        $model = $action->create($this->testUser, $data);
        $this->assertIsObject($model);
        $this->assertIsA($this->modelClass, $model);
        $this->assertEquals(1, ($this->modelClass)::count());
        $dbModel = ($this->modelClass)::first();
        $this->assertNotNull($dbModel);
        $this->assertEquals($model->getAttribute('id'), $dbModel->getAttribute('id'));
        foreach ($data as $key => $value) {
            $this->assertEquals($value, $model->$key);
            $this->assertEquals($value, $dbModel->$key);
            $this->assertEquals($model->$key, $dbModel->$key);
        }

        $event = $definition->event('create');
        $this->assertNotNull($event);
        Event::assertDispatched($event);
    }

    /**
     * Test if model can be updated via action
     *
     * @return void
     */
    public function test_update_via_action()
    {
        Event::fake();

        $original = $this->createModel();
        $data = $this->factory()->raw();
        $definition = app(ModuleRegistry::class)->definitionFor($this->modelClass);
        $contract = $definition->contract('update');
        $this->assertNotNull($contract);
        $action = $this->contractedAction($contract);
        $model = $action->update($this->testUser, $original, $data);
        $this->assertIsObject($model);
        $this->assertIsA($this->modelClass, $model);
        $this->assertEquals(1, ($this->modelClass)::count());
        $dbModel = ($this->modelClass)::first();
        $this->assertNotNull($dbModel);
        $this->assertEquals($model->getAttribute('id'), $dbModel->getAttribute('id'));
        $this->assertEquals($model->getAttribute('id'), $original->getAttribute('id'));
        foreach ($data as $key => $value) {
            $this->assertEquals($value, $model->$key);
            $this->assertEquals($value, $dbModel->$key);
            $this->assertEquals($model->$key, $dbModel->$key);
        }

        $event = $definition->event('update');
        $this->assertNotNull($event);
        Event::assertDispatched($event);
    }

    /**
     * Test if model can be deleted via action
     *
     * @return void
     */
    public function test_delete_via_action()
    {
        Event::fake();

        $original = $this->createModel();
        $this->assertEquals(1, ($this->modelClass)::count());
        $definition = app(ModuleRegistry::class)->definitionFor($this->modelClass);
        $contract = $definition->contract('delete');
        $this->assertNotNull($contract);
        $action = $this->contractedAction($contract);
        $result = $action->delete($this->testUser, $original);
        $this->assertTrue($result);
        $this->assertEquals(0, ($this->modelClass)::count());

        $event = $definition->event('delete');
        $this->assertNotNull($event);
        Event::assertDispatched($event);
    }

    // test via api

    /**
     * Test if model index can be retrieved via API call
     *
     * @return void
     */
    public function test_index_via_api()
    {
        $existing = $this->createModel();

        $apiRoute = app(ModuleRegistry::class)->definitionFor($this->modelClass)->routeName('api', 'index');
        $response = $this->actingAs($this->testUser, 'api')
            ->getJson(route($apiRoute));

        $response->assertStatus(200);
        $response->assertJson(fn (AssertableJson $json) => $json->has(1)
            ->first(fn (AssertableJson $json) => $json->where('id', $existing->getAttribute('id'))
                ->etc()
            )
        );
    }

    /**
     * Test if model can be retrieved via API call
     *
     * @return void
     */
    public function test_show_via_api()
    {
        $apiRoute = app(ModuleRegistry::class)->definitionFor($this->modelClass)->routeNameOrNull('api', 'show');
        if ($apiRoute === null) {
            $this->addToAssertionCount(1);

            return;
        }
        $existing = $this->createModel();
        $response = $this->actingAs($this->testUser, 'api')
            ->getJson(route($apiRoute));

        $response->assertStatus(200);
        $response->assertJson(fn (AssertableJson $json) => $json
            ->where('id', $existing->getAttribute('id'))
        );
    }

    /**
     * Test if model can be created via API call
     *
     * @return void
     */
    public function test_create_via_api()
    {
        $data = $this->factory()->raw();

        $apiRoute = app(ModuleRegistry::class)->definitionFor($this->modelClass)->routeName('api', 'store');
        $response = $this->actingAs($this->testUser, 'api')
            ->postJson(route($apiRoute), $data);

        $response->assertStatus(200);
        foreach ($data as $key => $value) {
            $response->assertJson([$key => $value]);
        }
    }

    /**
     * Test if model can be updated via API call
     *
     * @return void
     */
    public function test_update_via_api()
    {
        $existing = $this->createModel();
        $existingId = $existing->getAttribute('id');
        self::assertTrue(is_int($existingId) || is_string($existingId));
        $this->testUser->cities()->syncWithoutDetaching([$existingId => ['permission' => 'a']]);
        $this->assertTrue($this->testUser->can('update', $existing));

        $data = $this->factory()->raw();

        $apiRoute = app(ModuleRegistry::class)->definitionFor($this->modelClass)->routeName('api', 'update');
        $response = $this->actingAs($this->testUser, 'api')
            ->patchJson(route($apiRoute, $existing->getAttribute('id')), $data);

        $response->assertStatus(200);
        foreach ($data as $key => $value) {
            $response->assertJson([$key => $value]);
        }
        $this->testUser->adminCities()->sync([]);
    }

    /**
     * Test if model can be deleted via API call
     *
     * @return void
     */
    public function test_delete_via_api()
    {
        $existing = $this->createModel();
        $this->assertTrue($this->testUser->can('delete', $existing));

        $apiRoute = app(ModuleRegistry::class)->definitionFor($this->modelClass)->routeName('api', 'destroy');
        $response = $this->actingAs($this->testUser, 'api')
            ->delete(route($apiRoute, $existing->getAttribute('id')));

        $response->assertStatus(200);
        $this->assertEquals(0, ($this->modelClass)::count());

    }

    /**
     * Checks if a policy class exists for the model
     *
     * @return void
     */
    public function test_policy_exists()
    {
        $policy = Gate::getPolicyFor($this->modelClass);
        $this->assertNotNull($policy, 'There is no registered policy for '.$this->modelClass);
    }

    /**
     * Create a single model instance with the factory under test.
     *
     * @return Model Newly created model instance.
     */
    protected function createModel(): Model
    {
        $model = $this->factory()->create();
        $this->assertInstanceOf(Model::class, $model);

        return $model;
    }

    /**
     * Resolve the action bound to a model contract with its verb signatures.
     *
     * @param  string  $contract  Contract interface name of the resolved action.
     * @return ContractedModelAction Action exposing the contracted verbs.
     */
    protected function contractedAction(string $contract)
    {
        /** @var ContractedModelAction $action */
        $action = app($contract);

        return $action;
    }

    /**
     * Build the factory belonging to the model under test.
     *
     * @return Factory<*> Factory of the concrete model; subclasses narrow the template type.
     */
    protected function factory(): Factory
    {
        $factory = (new \ReflectionMethod($this->modelClass, 'factory'))->invoke(null);
        if (! $factory instanceof Factory) {
            self::fail('Factory konnte nicht erzeugt werden.');
        }

        /** @var Factory<Model> $factory */
        return $factory;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertNotEmpty($this->modelClass);
        $this->assertEquals(1, preg_match('/Tests\\\\Unit\\\\(.*)UnitTest/', get_called_class(), $matches));
        $this->assertGreaterThan(1, count($matches));
        $this->modelName = $matches[1];
        $this->testUser = User::factory()->create();
        $this->testUser->assignRole(RoleService::ROLE_SUPER_ADMIN);
    }
}
