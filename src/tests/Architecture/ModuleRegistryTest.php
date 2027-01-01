<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <christoph@toph.de>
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
use App\Models\Ads\AdChannel;
use App\Models\Ads\AdConfig;
use App\Models\Attachment;
use App\Models\AttachmentUploadSession;
use App\Models\Calendar\CalendarDefinition;
use App\Models\Calendar\CalendarEntry;
use App\Models\Comment;
use App\Models\District;
use App\Models\Leave\Pool;
use App\Models\Leave\Poolmaster;
use App\Models\Leave\Replacement;
use App\Models\Liturgy\Psalm;
use App\Models\Liturgy\Song;
use App\Models\Liturgy\Songbook;
use App\Models\Location;
use App\Models\OfferingSettlement;
use App\Models\OfferingSettlementCorrection;
use App\Models\Organization;
use App\Models\Parish;
use App\Models\People\Team;
use App\Models\People\TwoFactorRecoveryAudit;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Places\StreetRange;
use App\Models\Rites\Baptism;
use App\Models\Rites\Funeral;
use App\Models\Rites\Wedding;
use App\Models\Seating\Booking;
use App\Models\Seating\SeatingRow;
use App\Models\Seating\SeatingSection;
use App\Models\ServiceGroup;
use App\Models\Tag;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Sichert die vollständig explizite Modulregistrierung ohne Laufzeitkonventionen ab.
 */
class ModuleRegistryTest extends TestCase
{
    public function test_city_resolves_controllers_actions_contracts_views_admin_and_metadata_explicitly(): void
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
        self::assertSame('Admin/City/Index', $definition->vuePath('index'));
        self::assertSame('Admin/City/Editor', $definition->vuePath('editor'));
        self::assertSame('Kirchengemeinden', $definition->admin['title'] ?? null);
        self::assertSame('admin.cities.index', $definition->admin['route'] ?? null);
        self::assertSame('cities', $definition->pluralKey);
        self::assertSame('city', $definition->singularKey);
        self::assertSame('city', $definition->propKey);
        self::assertSame('id', $definition->routeKey);
        self::assertSame('City', $definition->inputKey);
        self::assertSame('name', array_key_first($definition->validationRules));
        self::assertInstanceOf(UpdateCity::class, app($registry->requireContractFor(City::class, 'update')));
    }

    public function test_registry_contains_every_crud_module(): void
    {
        $expected = [
            AdChannel::class,
            AdConfig::class,
            Attachment::class,
            AttachmentUploadSession::class,
            Comment::class,
            Pool::class,
            Poolmaster::class,
            Replacement::class,
            Psalm::class,
            Song::class,
            Songbook::class,
            Location::class,
            OfferingSettlement::class,
            OfferingSettlementCorrection::class,
            Parish::class,
            Team::class,
            TwoFactorRecoveryAudit::class,
            CalendarDefinition::class,
            CalendarEntry::class,
            City::class,
            StreetRange::class,
            Baptism::class,
            Funeral::class,
            Wedding::class,
            Booking::class,
            SeatingRow::class,
            SeatingSection::class,
            ServiceGroup::class,
            Tag::class,
            Organization::class,
            District::class,
        ];
        sort($expected);
        $registered = app(ModuleRegistry::class)->modelClasses();
        sort($registered);
        self::assertSame($expected, $registered);
    }

    public function test_all_module_definitions_are_complete_and_internally_consistent(): void
    {
        $registry = app(ModuleRegistry::class);
        foreach ($registry->all() as $definition) {
            self::assertTrue(class_exists($definition->modelClass), $definition->key.': Modell fehlt.');
            self::assertTrue(is_subclass_of($definition->modelClass, Model::class), $definition->key.': Modell ist kein Eloquent-Modell.');
            self::assertNotSame('', $definition->singularKey, $definition->key.': Singularschlüssel fehlt.');
            self::assertNotSame('', $definition->pluralKey, $definition->key.': Pluralschlüssel fehlt.');
            self::assertNotSame('', $definition->propKey, $definition->key.': Prop-Schlüssel fehlt.');
            self::assertNotSame('', $definition->routeKey, $definition->key.': Routenschlüssel fehlt.');
            self::assertNotSame('', $definition->inputKey, $definition->key.': Eingabeschlüssel fehlt.');
            self::assertNotSame('', $definition->vuePath('index'), $definition->key.': Index-Vue-Pfad fehlt.');
            self::assertNotSame('', $definition->vuePath('editor'), $definition->key.': Editor-Vue-Pfad fehlt.');
            if ($definition->webController !== null) {
                self::assertTrue(class_exists($definition->webController), $definition->key.': Web-Controller fehlt.');
            }
            if ($definition->apiController !== null) {
                self::assertTrue(class_exists($definition->apiController), $definition->key.': API-Controller fehlt.');
            }
            foreach ($definition->contracts as $verb => $contract) {
                self::assertTrue(interface_exists($contract), $definition->key.': Vertrag fehlt: '.$verb);
                $action = $definition->action($verb);
                self::assertNotNull($action, $definition->key.': Aktion fehlt: '.$verb);
                self::assertTrue(class_exists($action), $definition->key.': Aktionsklasse fehlt: '.$action);
                self::assertTrue(is_subclass_of($action, $contract), $definition->key.': Aktion erfüllt Vertrag nicht: '.$verb);
            }
            foreach ($definition->actions as $verb => $action) {
                self::assertTrue(class_exists($action), $definition->key.': Aktionsklasse fehlt: '.$action);
                self::assertNotNull($definition->contract($verb), $definition->key.': Vertrag zur Aktion fehlt: '.$verb);
            }
            foreach ($definition->events as $verb => $event) {
                self::assertTrue(class_exists($event), $definition->key.': Ereignisklasse fehlt: '.$event);
            }
            foreach (['web', 'api'] as $group) {
                $routes = $definition->routeDefinitions($group);
                if ($routes === []) {
                    continue;
                }
                $controller = $group === 'web' ? $definition->webController : $definition->apiController;
                self::assertNotNull($controller, $definition->key.': '.$group.'-Controller fehlt.');
                foreach ($routes as $name => $route) {
                    self::assertNotSame('', $name, $definition->key.': Routenname fehlt.');
                    self::assertTrue(method_exists($controller, $route['action']), $definition->key.': Controlleraktion fehlt: '.$route['action']);
                    self::assertNotEmpty($route['methods'], $definition->key.': HTTP-Methoden fehlen: '.$name);
                    self::assertStringStartsWith('/', $route['uri'], $definition->key.': Route-URI muss absolut deklariert sein: '.$name);
                }
            }
            if ($definition->admin !== null) {
                self::assertNotSame('', $definition->admin['title']);
                self::assertNotSame('', $definition->admin['group']);
                self::assertNotSame('', $definition->admin['icon']);
                self::assertNotSame('', $definition->admin['ability']);
                self::assertTrue(Route::has($definition->admin['route']), $definition->key.': Admin-Route fehlt.');
            }
        }
    }

    public function test_explicit_route_declarations_match_the_registered_routes(): void
    {
        $registry = app(ModuleRegistry::class);
        foreach ($registry->all() as $definition) {
            foreach (['web' => 'webController', 'api' => 'apiController'] as $group => $controllerProperty) {
                $routes = $definition->routeDefinitions($group);
                if ($routes === []) {
                    continue;
                }
                $controller = $definition->{$controllerProperty};
                self::assertNotNull($controller);
                foreach ($routes as $name => $route) {
                    $registered = Route::getRoutes()->getByName($name);
                    self::assertNotNull($registered, $definition->key.': Route fehlt: '.$name);
                    self::assertSame(ltrim($route['uri'], '/'), $registered->uri(), $definition->key.': URI weicht ab: '.$name);
                    self::assertSame($route['methods'], $registered->methods(), $definition->key.': Methoden weichen ab: '.$name);
                    self::assertSame($controller.'@'.$route['action'], $registered->getActionName(), $definition->key.': Aktion weicht ab: '.$name);
                }
            }
        }
    }

    public function test_registered_models_contain_no_legacy_convention_api(): void
    {
        self::assertFalse(class_exists('App\\Models\\AbstractModel', false));
        self::assertFileDoesNotExist(app_path('Models/AbstractModel.php'));
        $legacyMethods = [
            'getRoutes',
            'getSingleRoute',
            'getSingleRouteName',
            'getVuePath',
            'getContractName',
            'getActionName',
            'getAdminModuleConfig',
            'getEmptyModel',
            'fillDefaults',
            'controllerClass',
            'apiControllerClass',
            'singularKey',
            'pluralKey',
            'propKey',
            'modelName',
            'relatedClass',
            'relatedName',
            'relatedUrl',
            'registerRoutes',
            'registerApiRoutes',
            'registerContracts',
        ];
        $legacyProperties = [
            'prefix',
            'prefixPlural',
            'path',
            'exceptRoutes',
            'validationRules',
            'routes',
            'adminTitle',
            'adminIcon',
            'adminGroup',
            'relationsForIndex',
            'relationsForEditor',
            'modelKeyInRoute',
        ];
        foreach (app(ModuleRegistry::class)->modelClasses() as $modelClass) {
            foreach ($legacyMethods as $method) {
                self::assertFalse(method_exists($modelClass, $method), $modelClass.' enthält noch die Konventionsmethode '.$method.'().');
            }
            foreach ($legacyProperties as $property) {
                self::assertFalse(property_exists($modelClass, $property), $modelClass.' enthält noch die Konventionseigenschaft $'.$property.'.');
            }
        }
    }

    public function test_empty_editor_models_follow_explicit_module_configuration(): void
    {
        $registry = app(ModuleRegistry::class);

        $pool = $registry->newEmptyModel(Pool::class);
        self::assertInstanceOf(Pool::class, $pool);
        self::assertSame('', $pool->name);
        self::assertInstanceOf(SupportCollection::class, $pool->getRelation('cities'));
        self::assertInstanceOf(SupportCollection::class, $pool->getRelation('users'));
        self::assertCount(0, $pool->getRelation('cities'));

        $song = $registry->newEmptyModel(Song::class);
        self::assertInstanceOf(Song::class, $song);
        self::assertSame('', $song->title);
        self::assertInstanceOf(EloquentCollection::class, $song->getRelation('verses'));
        self::assertInstanceOf(EloquentCollection::class, $song->getRelation('songbooks'));

        $poolmaster = $registry->newEmptyModel(Poolmaster::class);
        self::assertInstanceOf(Poolmaster::class, $poolmaster);
        self::assertArrayNotHasKey('name', $poolmaster->getAttributes());

        $booking = $registry->newEmptyModel(Booking::class);
        self::assertInstanceOf(Booking::class, $booking);
        self::assertSame(1, $booking->number);
        self::assertSame([], $registry->emptyDefaultsFor(City::class)['default_ministries']);
    }

    public function test_registry_rejects_unknown_modules_and_resolves_validation_and_relations(): void
    {
        $registry = app(ModuleRegistry::class);
        $this->expectException(InvalidArgumentException::class);
        $registry->definitionFor(User::class);
    }

    public function test_validation_rules_and_relations_are_available_explicitly(): void
    {
        $registry = app(ModuleRegistry::class);
        self::assertSame(['cities', 'users'], $registry->relationsForIndex(Pool::class));
        self::assertSame(['verses', 'songbooks'], $registry->relationsForEditor(Song::class));
        self::assertSame('required|max:255', $registry->validationRulesFor(Tag::class)['name']);
        self::assertSame('nullable|bool', $registry->validationRulesFor(Song::class)['verses.*.refrain_before']);
    }

    public function test_contract_binding_does_not_use_implicit_fallbacks(): void
    {
        $registry = app(ModuleRegistry::class);
        self::assertNull($registry->contractFor(Comment::class, 'update'));
        self::assertNull($registry->actionFor(Comment::class, 'update'));
        self::assertSame('admin.songs.index', $registry->adminFor(Song::class)['route'] ?? null);
        self::assertNull($registry->adminFor(Poolmaster::class));
    }

    public function test_all_registered_web_and_api_route_names_exist_once(): void
    {
        $names = [];
        foreach (app(ModuleRegistry::class)->all() as $definition) {
            foreach (['web', 'api'] as $group) {
                foreach (array_keys($definition->routeDefinitions($group)) as $name) {
                    self::assertArrayNotHasKey($name, $names, 'Routenname doppelt deklariert: '.$name);
                    $names[$name] = $definition->key;
                    self::assertTrue(Route::has($name), 'Route fehlt: '.$name);
                }
            }
        }
        self::assertTrue(Route::has('admin.cities.index'));
        self::assertTrue(Route::has('admin.city.update'));
        self::assertTrue(Route::has('api.cities.index'));
        self::assertTrue(Route::has('api.city.update'));
    }
}
