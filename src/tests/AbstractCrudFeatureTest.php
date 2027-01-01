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
use App\Models\People\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

abstract class AbstractCrudFeatureTest extends TestCase
{
    /** @var string Name of the administrative module derived from the concrete test class. */
    protected $modelName = '';

    /** @var class-string<Model> Model class exercised by the concrete feature test. */
    protected $modelClass;

    /** @var User */
    protected $testUser = null;

    // test via web

    /**
     * Die Listenansicht liefert genau einen bereits angelegten Datensatz.
     */
    public function test_index_view_works(): void
    {
        $roles = config('roles.roles');
        $this->assertCount(count(is_array($roles) ? $roles : []), Role::all());

        /** @var Model $existing Über die Factory angelegter Test-Datensatz. */
        $existing = $this->typedFactory()->createOne();
        $definition = app(ModuleRegistry::class)->definitionFor($this->modelClass);
        $indexRoute = route($definition->routeName('web', 'index'));
        $indexComponent = $definition->requireVuePath('index');
        $pluralKey = $definition->pluralKey;

        $response = $this->actingAs($this->testUser)->get($indexRoute);
        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component($indexComponent)
                ->has($pluralKey, 1)
                ->has($pluralKey.'.0', fn (Assert $page) => $page
                    ->where('id', $existing->getKey())
                    ->etc()
                )
                ->etc()
            );
    }

    /**
     * Die Bearbeitungsansicht liefert den angelegten Datensatz zur Bearbeitung.
     */
    public function test_editor_view_works(): void
    {
        $roles = config('roles.roles');
        $this->assertCount(count(is_array($roles) ? $roles : []), Role::all());

        /** @var Model $existing Über die Factory angelegter Test-Datensatz. */
        $existing = $this->typedFactory()->createOne();
        $definition = app(ModuleRegistry::class)->definitionFor($this->modelClass);
        $editRoute = route($definition->routeName('web', 'edit'), $existing->getKey());
        $editorComponent = $definition->requireVuePath('editor');
        $singularKey = $definition->singularKey;

        $response = $this->actingAs($this->testUser)->get($editRoute);
        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component($editorComponent)
                ->has($singularKey, fn (Assert $page) => $page
                    ->where('id', $existing->getKey())
                    ->etc()
                )
                ->etc()
            );
    }

    /**
     * Test if model can be created via the frontend
     *
     * @return void
     */
    public function test_create_via_frontend()
    {
        $data = $this->typedFactory()->raw();

        $routeName = app(ModuleRegistry::class)->definitionFor($this->modelClass)->routeName('web', 'store');
        $response = $this->actingAs($this->testUser, 'web')
            ->post(route($routeName), $data);

        $response->assertStatus(302);
        $this->assertEquals(1, ($this->modelClass)::count());
        $created = ($this->modelClass)::first();
        self::assertNotNull($created);
        $response->assertRedirect($this->getActionRedirectUrl($created));
        foreach ($data as $key => $value) {
            $this->assertEquals($value, $created->$key);
        }
    }

    /**
     * Test if model can be updated via the frontend
     *
     * @return void
     */
    public function test_update_via_frontend()
    {
        /** @var Model $existing Über die Factory angelegter Test-Datensatz. */
        $existing = $this->typedFactory()->createOne();
        $this->assertTrue($this->testUser->can('update', $existing));

        $data = $this->typedFactory()->raw();

        $routeName = app(ModuleRegistry::class)->definitionFor($this->modelClass)->routeName('web', 'update');
        $response = $this->actingAs($this->testUser, 'web')
            ->patchJson(route($routeName, $existing->getKey()), $data);

        $response->assertStatus(302);
        $this->assertEquals(1, ($this->modelClass)::count());

        $updated = ($this->modelClass)::first();
        self::assertNotNull($updated);
        $response->assertRedirect($this->getActionRedirectUrl($existing));
        foreach ($data as $key => $value) {
            $this->assertEquals($value, $updated->$key);
        }
    }

    /**
     * Test if model can be deleted via the frontend
     *
     * @return void
     */
    public function test_delete_frontend()
    {
        /** @var Model $existing Über die Factory angelegter Test-Datensatz. */
        $existing = $this->typedFactory()->createOne();
        $existingClone = clone $existing;
        $this->assertTrue($this->testUser->can('delete', $existing));

        $routeName = app(ModuleRegistry::class)->definitionFor($this->modelClass)->routeName('web', 'destroy');
        $response = $this->actingAs($this->testUser, 'web')
            ->delete(route($routeName, $existing->getKey()));

        $response->assertStatus(302)
            ->assertRedirect($this->getActionRedirectUrl($existingClone));
        $this->assertEquals(0, ($this->modelClass)::count());
    }

    /**
     * Get the expected redirect URL after an action.
     *
     * @param  Model|null  $model  Modell, dessen Aktion die Weiterleitung ausgelöst hat.
     */
    protected function getActionRedirectUrl($model = null): string
    {
        return route(app(ModuleRegistry::class)->definitionFor($this->modelClass)->routeName('web', 'index'));
    }

    /**
     * Factory for the model class under test.
     *
     * @return object Factory-Instanz des konkreten Modells.
     */
    protected function factory(): object
    {
        $factory = (new \ReflectionMethod($this->modelClass, 'factory'))->invoke(null);
        if (! is_object($factory)) {
            self::fail('Factory konnte nicht erzeugt werden.');
        }

        return $factory;
    }

    /**
     * Factory des getesteten Modells mit dem für die Tests benötigten generischen Typ.
     *
     * @return Factory<Model>
     */
    private function typedFactory(): Factory
    {
        /** @var Factory<Model> $factory Vom Test modellbezogene Factory. */
        $factory = $this->factory();

        return $factory;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertNotEmpty($this->modelClass);
        $this->assertEquals(1, preg_match('/Tests\\\\Feature\\\\(.*)FeatureTest/', get_called_class(), $matches));
        $this->assertGreaterThan(1, count($matches));
        $this->modelName = $matches[1];
        $this->testUser = User::factory()->create();
    }
}
