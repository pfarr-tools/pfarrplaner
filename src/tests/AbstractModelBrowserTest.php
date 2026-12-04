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

use App\Models\AbstractModel as BaseAbstractModel;
use App\Models\Ads\AdConfig;
use App\Models\Attachment;
use App\Models\AttachmentUploadSession;
use App\Models\Calendar\Occurence;
use App\Models\Comment;
use App\Models\Leave\Poolmaster;
use App\Models\Leave\Replacement;
use App\Models\Parish;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Places\StreetRange;
use App\Models\Rites\Funeral;
use App\Models\Rites\Wedding;
use App\Models\Seating\SeatingRow;
use App\Models\Seating\SeatingSection;
use App\Models\ServiceGroup;
use App\Services\RoleService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;

abstract class AbstractModelBrowserTest extends DuskTestCase
{
    use DatabaseTruncation;

    /**
     * Führt den Dusk-Callback sofort aus, damit geprüfte Ausnahmen nachvollziehbar bleiben.
     *
     * @param  \Closure  $callback  Callback, der die Browser-Instanzen erhält.
     *
     * @param-immediately-invoked-callable  $callback
     *
     * @return Browser|void
     */
    public function browse(\Closure $callback)
    {
        return parent::browse($callback);
    }

    /**
     * Zu testende Modellklasse, sofern eine konkrete Browser-Testklasse sie festlegt.
     *
     * @var class-string<BaseAbstractModel>|null
     */
    protected $modelClass = null;

    /**
     * Seeder, der vor den Browser-Tests die Rollen und Berechtigungen anlegt.
     *
     * @var class-string<Seeder>
     */
    protected $seeder = RoleSeeder::class;

    /**
     * Angemeldeter Superadmin, dessen Rechte die Browser-Tests prüfen.
     */
    protected User $testUser;

    protected const MODEL_FIELD_CANDIDATES = [
        'name',
        'title',
        'candidate_name',
        'buried_name',
        'spouse1_name',
        'text',
        'code',
    ];

    protected const EXCLUDED_MODEL_CLASSES = [
        AdConfig::class,
        Attachment::class,
        AttachmentUploadSession::class,
        Comment::class,
        Occurence::class,
        Parish::class,
        Poolmaster::class,
        Replacement::class,
        Funeral::class,
        Wedding::class,
        SeatingRow::class,
        SeatingSection::class,
        ServiceGroup::class,
        StreetRange::class,
    ];

    /**
     * Test, if an Admin module is present
     *
     * @return void
     */
    public function test_has_admin_module()
    {
        if ($this->modelClass === null) {
            $this->addToAssertionCount(1);

            return;
        }
        if ($this->skipTestIfNoAdminModule()) {
            return;
        }
        auth()->login($this->testUser);
        /** @var array{text: string, group: string, icon: string, url: string, active: bool, inertia: true} $config */
        $config = ($this->modelClass)::getAdminModuleConfig();
        auth()->logout();

        $this->browse(function (Browser $browser) {
            $browser->loginAs($this->testUser, 'web')
                ->visit(route('admin.index'))
                ->waitFor('#app', 10)
                ->assertDontSee('500')
                ->assertDontSee('Whoops')
                ->assertDontSee('404');
        });

        $this->browse(function (Browser $browser) use ($config) {
            $browser->loginAs($this->testUser, 'web')
                ->visit(route('admin.index'))
                ->waitFor('#app', 10)
                ->assertSee($config['text']);
        });
    }

    /**
     * @return void
     */
    public function test_new_record_is_visible_in_index()
    {
        if ($this->modelClass === null) {
            $this->addToAssertionCount(1);

            return;
        }
        if ($this->skipTestIfNoAdminModule()) {
            return;
        }
        $modelClass = $this->modelClass;
        $existing = $this->createBrowserModel($modelClass);
        $this->assertTrue($this->testUser->can('update', $existing));
        $this->browse(function (Browser $browser) use ($existing, $modelClass) {
            $browser->loginAs($this->testUser, 'web')->visit($modelClass::getSingleRoute('web', 'index'))
                ->waitFor('#app', 10)
                ->assertSee($this->expectedBrowserText($modelClass, $existing));
        });

    }

    /**
     * @return list<array{0: class-string<BaseAbstractModel>}>
     */
    protected static function browserModelProvider(): array
    {
        $models = [];
        $directory = new \RecursiveDirectoryIterator(dirname(__DIR__).'/app/Models');
        /** @var \RecursiveIteratorIterator<\RecursiveDirectoryIterator> $iterator */
        $iterator = new \RecursiveIteratorIterator($directory);

        foreach ($iterator as $file) {
            /** @var \SplFileInfo $file Datei aus dem Modellverzeichnis. */
            if ((! $file->isFile()) || ($file->getExtension() !== 'php') || Str::contains($file->getPathname(), 'Abstract')) {
                continue;
            }

            $relativePath = Str::after($file->getPathname(), dirname(__DIR__).'/app/Models/');
            $className = substr('App\\Models\\'.Str::replace(DIRECTORY_SEPARATOR, '\\', $relativePath), 0, -4);
            if (! class_exists($className)
                || ! is_subclass_of($className, BaseAbstractModel::class)
                || in_array($className, self::EXCLUDED_MODEL_CLASSES, true)
            ) {
                continue;
            }

            if (count(static::getGetRouteVerbs($className)) === 0) {
                continue;
            }

            $models[] = [$className];
        }

        usort($models, fn (array $left, array $right) => strcmp($left[0], $right[0]));

        return $models;
    }

    /**
     * @param  class-string<BaseAbstractModel>  $modelClass
     * @return list<string>
     */
    protected static function getGetRouteVerbs(string $modelClass): array
    {
        $verbs = [];
        foreach (($modelClass)::getRoutes()['web'] ?? [] as $routeData) {
            if (in_array('GET', $routeData['httpVerbs'], true) || in_array('HEAD', $routeData['httpVerbs'], true)) {
                $verbs[] = $routeData['verb'];
            }
        }

        return array_values(array_unique($verbs));
    }

    /**
     * @param  class-string<BaseAbstractModel>  $modelClass
     */
    protected static function hasGetRouteVerb(string $modelClass, string $verb): bool
    {
        return in_array($verb, static::getGetRouteVerbs($modelClass), true);
    }

    /**
     * @param  class-string<BaseAbstractModel>  $modelClass
     */
    protected static function shouldCheckAdminModule(string $modelClass): bool
    {
        if ($modelClass === City::class) {
            return false;
        }

        return ! empty($modelClass::$adminIcon ?? null);
    }

    /**
     * @param  class-string<BaseAbstractModel>  $modelClass
     */
    protected function createBrowserModel(string $modelClass): BaseAbstractModel
    {
        /** @var BaseAbstractModel $model */
        $model = $modelClass::factory()->create();
        $field = $this->browserFieldName($modelClass, $model);

        if (($field !== null) && (($value = $this->browserTextSeed($modelClass, $field)) !== null)) {
            $model->{$field} = $value;
            $model->save();
            $model->refresh();
        }

        $this->prepareBrowserAccessForModel($model);

        return $model;
    }

    /**
     * Ensure the browser user can see city-scoped models created by factories.
     *
     * @param  BaseAbstractModel  $model  Modell, dessen Stadtzugriff vorbereitet wird.
     */
    protected function prepareBrowserAccessForModel(BaseAbstractModel $model): void
    {
        $cityId = $model->getAttribute('city_id');
        if ((! is_int($cityId) && ! is_string($cityId)) || $cityId === '' || $cityId === 0) {
            return;
        }

        $this->testUser->cities()->syncWithoutDetaching([
            $cityId => ['permission' => 'w'],
        ]);
        $this->testUser->unsetRelation('cities');
        $this->testUser->unsetRelation('writableCities');
    }

    /**
     * @param  class-string<BaseAbstractModel>  $modelClass
     * @param  BaseAbstractModel  $model  Modell, dessen Textfeld bestimmt wird.
     */
    protected function browserFieldName(string $modelClass, BaseAbstractModel $model): ?string
    {
        foreach (self::MODEL_FIELD_CANDIDATES as $field) {
            if (array_key_exists($field, $model->getAttributes())) {
                return $field;
            }
        }

        return null;
    }

    /**
     * @param  class-string<BaseAbstractModel>  $modelClass
     */
    protected function browserTextSeed(string $modelClass, string $field): ?string
    {
        $basename = Str::of(class_basename($modelClass))->headline()->replace(' ', '');
        $suffix = match ($field) {
            'code' => 'BT'.strtoupper(substr($basename, 0, 1)),
            default => 'Browser Test '.$basename,
        };

        return $suffix;
    }

    /**
     * @param  class-string<BaseAbstractModel>  $modelClass
     * @param  BaseAbstractModel|null  $model  Model whose displayed text is expected.
     * @return string Text that the browser should find on the model page.
     */
    protected function expectedBrowserText(string $modelClass, ?BaseAbstractModel $model = null): string
    {
        if ($model !== null) {
            $field = $this->browserFieldName($modelClass, $model);
            if ($field !== null) {
                $value = $model->{$field};
                if (filled($value) && is_scalar($value)) {
                    return (string) $value;
                }
            }

            $label = $model->label ?? null;
            if (filled($label) && is_scalar($label)) {
                return (string) $label;
            }

            $key = $model->getKey();

            return is_scalar($key) ? (string) $key : '';
        }

        return class_basename($modelClass);
    }

    /**
     * @param  class-string<BaseAbstractModel>  $modelClass
     * @param  BaseAbstractModel|null  $model  Model passed as the route parameter, if any.
     * @return string Absolute URL for the requested model verb.
     */
    protected function routeForVerb(string $modelClass, string $verb, ?BaseAbstractModel $model = null): string
    {
        $routeName = $modelClass::getSingleRouteName('web', $verb);
        $key = $model?->getKey();
        $parameters = (is_int($key) || is_string($key)) ? ['modelId' => $key] : [];

        return route($routeName, $parameters);
    }

    /**
     * Open a page as the browser test user and check that it rendered the expected text.
     *
     * @param  Browser  $browser  Dusk browser instance.
     * @param  string  $url  URL to open.
     * @param  string|null  $expectedText  Text that must be present in the page source.
     */
    protected function assertPageLoadsWithContent(Browser $browser, string $url, ?string $expectedText = null): void
    {
        $browser->loginAs($this->testUser, 'web')
            ->visit($url)
            ->waitFor('#app', 10)
            ->assertDontSee('500')
            ->assertDontSee('Whoops')
            ->assertDontSee('404');

        if (($expectedText !== null) && ($expectedText !== '')) {
            $browser->assertSourceHas($expectedText);
        }
    }

    /**
     * Skip the test when the model has no separate admin module.
     *
     * @return bool True when the calling test should stop because no module is available.
     */
    protected function skipTestIfNoAdminModule(): bool
    {
        if ($this->modelClass === null) {
            return true;
        }
        $config = ($this->modelClass)::getAdminModuleConfig();
        if (($config === false) || ($config === []) || ($config === null)) {
            $this->addToAssertionCount(1);

            return true;
        }

        return false;
    }

    /**
     * Create the super admin used for browser authentication and model access checks.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->testUser = User::factory()->create();
        $this->testUser->assignRole(RoleService::ROLE_SUPER_ADMIN);
    }
}
