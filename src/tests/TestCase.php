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

use App\Models\People\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Class TestCase
 */
abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;
    use RefreshDatabase;

    /** @var bool Ob die Datenbank vor jedem Test mit Seedern befüllt wird. */
    protected $seed = true;

    /** @var class-string<RoleSeeder> Seeder-Klasse für die Testumgebung. */
    protected $seeder = RoleSeeder::class;

    /*
    protected function output($line)
    {
        fwrite(STDERR, $line . PHP_EOL);
    }
    */

    protected function setUp(): void
    {
        $this->assertSafeTestEnvironment();
        parent::setUp();
        Storage::fake();

        Factory::guessFactoryNamesUsing(self::guessFactoryName(...));
    }

    /**
     * Authenticate persisted users with database attributes absent from factory-created models.
     *
     * Laravel's auth provider hydrates every column when resolving a request user. Factory-created
     * models only contain explicitly supplied attributes, so fill their missing persisted columns
     * before acting as them to keep feature tests representative while Eloquent strict mode is on.
     *
     * @param  AuthenticatableContract  $user  User for the test request.
     * @param  string|null  $guard  Authentication guard to use.
     * @return static The current test case.
     */
    public function actingAs(AuthenticatableContract $user, $guard = null)
    {
        if ($user instanceof User && $user->exists) {
            $storedUser = User::query()->find($user->getKey());
            if ($storedUser instanceof User) {
                $currentAttributes = $user->getAttributes();
                $missingAttributes = array_diff_key($storedUser->getAttributes(), $currentAttributes);
                $attributes = array_replace($storedUser->getAttributes(), $user->getAttributes());
                $user->setRawAttributes($attributes);
                $user->syncOriginalAttributes(array_keys($missingAttributes));
            }
        }

        parent::actingAs($user, $guard);

        return $this;
    }

    /**
     * Ensure PHPUnit cannot target the development or production database.
     *
     * This check runs before RefreshDatabase can migrate or reset a connection.
     */
    private function assertSafeTestEnvironment(): void
    {
        $environment = $this->readEnvironmentValue('APP_ENV');
        $connection = $this->readEnvironmentValue('DB_CONNECTION');
        $database = $this->readEnvironmentValue('DB_DATABASE');
        $sqliteDatabase = $database === ':memory:'
            || str_contains((string) $database, 'testing')
            || str_ends_with((string) $database, '.test.sqlite');
        $isolatedMariaDb = $connection === 'mysql'
            && $this->readEnvironmentValue('DB_HOST') === 'mariadb'
            && $this->readEnvironmentValue('DB_PORT') === '3306'
            && $database === 'pfarrplaner_mariadb_test'
            && $this->readEnvironmentValue('DB_USERNAME') === 'pfarrplaner_test';

        if ($environment !== 'testing'
            || ! (($connection === 'sqlite' && $sqliteDatabase) || $isolatedMariaDb)
        ) {
            throw new \RuntimeException(
                'PHPUnit abgebrochen: testing benötigt SQLite mit isolierter Datenbank oder die ausdrücklich isolierte MariaDB-Testumgebung.'
            );
        }
    }

    /**
     * Ermittelt die Factory-Klasse zu einer Modellklasse.
     *
     * @param  class-string<Model>  $modelName  Vollqualifizierte Modellklasse.
     * @return class-string<Factory<Model>> Factory-Klasse des Modells.
     */
    private static function guessFactoryName(string $modelName): string
    {
        /** @var class-string<Factory<Model>> $factoryClass Klasse der zum Modell passenden Factory. */
        $factoryClass = Str::replace('App\\Models\\', '\\Database\\Factories\\', $modelName).'Factory';

        return $factoryClass;
    }

    /**
     * Liest eine Umweltvariable aus getenv() oder $_ENV als Zeichenkette.
     *
     * @param  string  $key  Name der Umweltvariable.
     * @return string|null Zeichenkette aus der Umgebung oder null, wenn sie fehlt.
     */
    private function readEnvironmentValue(string $key): ?string
    {
        $value = getenv($key);
        if (is_string($value) && $value !== '') {
            return $value;
        }

        $fromEnvironment = $_ENV[$key] ?? null;

        return is_string($fromEnvironment) ? $fromEnvironment : null;
    }
}
