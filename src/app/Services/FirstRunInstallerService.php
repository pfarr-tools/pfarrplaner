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

namespace App\Services;

use App\Models\People\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Stringable;

/**
 * Begleitet die Erstinstallation der Anwendung.
 *
 * Der Dienst befüllt eine Umgebungsdatei-Vorlage mit den eingegebenen Werten,
 * schreibt die Datei, legt bei SQLite eine leere Datenbank an und übernimmt die
 * Einstellungen in die laufende Konfiguration. Außerdem legt er den ersten
 * Super-Administrator an und vergibt die dafür nötige Rolle.
 */
class FirstRunInstallerService
{
    /**
     * Build the environment file contents from a template and the collected values.
     *
     * @param  string  $template  Environment file template to populate.
     * @param  array<string, mixed>  $values  Environment values keyed by variable name.
     * @return string Populated environment file contents.
     */
    public function buildEnvironmentFile(string $template, array $values): string
    {
        foreach ($values as $key => $value) {
            $template = $this->replaceEnvironmentValue($template, $key, $value);
        }

        return rtrim($template).PHP_EOL;
    }

    /**
     * @param  string  $path  Environment file path.
     * @param  string  $contents  File contents.
     */
    public function writeEnvironmentFile(string $path, string $contents): bool
    {
        return @file_put_contents($path, $contents) !== false;
    }

    /**
     * @param  string  $path  Database file path.
     */
    public function ensureSqliteDatabaseExists(string $path): void
    {
        $directory = dirname($path);

        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        if (! file_exists($path)) {
            touch($path);
        }
    }

    /**
     * Apply the collected environment values to the running process configuration.
     *
     * @param  array<string, mixed>  $values  Environment values keyed by variable name.
     */
    public function applyRuntimeConfiguration(array $values): void
    {
        foreach ($values as $key => $value) {
            $this->setEnvironmentValue($key, $value);
        }

        config([
            'app.name' => $values['APP_NAME'],
            'app.env' => $values['APP_ENV'],
            'app.debug' => $this->toBoolean($values['APP_DEBUG']),
            'app.url' => $values['APP_URL'],
            'app.key' => $values['APP_KEY'],
            'app.administrator' => $values['APP_ADMINISTRATOR'],
            'database.default' => $values['DB_CONNECTION'],
            'database.key' => $values['DATABASE_KEY'],
            'mail.from.address' => $values['MAIL_FROM_ADDRESS'],
            'mail.from.name' => $values['MAIL_FROM_NAME'],
        ]);

        switch ($values['DB_CONNECTION']) {
            case 'sqlite':
                config([
                    'database.connections.sqlite.database' => $values['DB_DATABASE'],
                ]);
                break;
            case 'pgsql':
                config([
                    'database.connections.pgsql.host' => $values['DB_HOST'],
                    'database.connections.pgsql.port' => $values['DB_PORT'],
                    'database.connections.pgsql.database' => $values['DB_DATABASE'],
                    'database.connections.pgsql.username' => $values['DB_USERNAME'],
                    'database.connections.pgsql.password' => $values['DB_PASSWORD'],
                ]);
                break;
            case 'sqlsrv':
                config([
                    'database.connections.sqlsrv.host' => $values['DB_HOST'],
                    'database.connections.sqlsrv.port' => $values['DB_PORT'],
                    'database.connections.sqlsrv.database' => $values['DB_DATABASE'],
                    'database.connections.sqlsrv.username' => $values['DB_USERNAME'],
                    'database.connections.sqlsrv.password' => $values['DB_PASSWORD'],
                ]);
                break;
            case 'mysql':
            default:
                config([
                    'database.connections.mysql.host' => $values['DB_HOST'],
                    'database.connections.mysql.port' => $values['DB_PORT'],
                    'database.connections.mysql.database' => $values['DB_DATABASE'],
                    'database.connections.mysql.username' => $values['DB_USERNAME'],
                    'database.connections.mysql.password' => $values['DB_PASSWORD'],
                    'database.connections.mysql.unix_socket' => $values['DB_SOCKET'],
                ]);
                break;
        }

        DB::purge();
    }

    /**
     * Create or update the initial super administrator from the collected profile data.
     *
     * @param  array{title: string, first_name: string, last_name: string, email: string}  $data  Initial administrator profile.
     * @return User Created or updated administrator.
     */
    public function createOrUpdateAdminUser(array $data): User
    {
        app(RoleConfigurationSynchronizer::class)->synchronize();
        $this->ensureRoleExists(RoleService::ROLE_SUPER_ADMIN);

        /** @var User $user */
        $user = User::query()->firstOrNew(['email' => $data['email']]);
        $user->fill([
            'title' => $data['title'],
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => $data['email'],
            'is_official_user' => true,
            'must_change_password' => false,
        ]);
        $user->email_verified_at = now();
        $user->remember_token = Str::random(10);
        $user->save();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user->syncRoles([RoleService::ROLE_SUPER_ADMIN]);

        return $user;
    }

    /** Ensure that the role required by the first administrator exists. */
    protected function ensureRoleExists(string $name): void
    {
        Role::query()->firstOrCreate([
            'name' => $name,
            'guard_name' => 'web',
        ]);
    }

    /** Replace or append one value in the generated environment file. */
    protected function replaceEnvironmentValue(string $template, string $key, mixed $value): string
    {
        $line = $key.'='.$this->formatEnvironmentValue($value);
        $pattern = '/^'.preg_quote($key, '/').'=.*$/m';

        if (preg_match($pattern, $template) === 1) {
            return preg_replace($pattern, $line, $template, 1) ?? $template;
        }

        return rtrim($template).PHP_EOL.$line.PHP_EOL;
    }

    /** Format a value according to the environment-file quoting rules. */
    protected function formatEnvironmentValue(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        $value = is_scalar($value) || $value instanceof Stringable ? (string) $value : '';

        if ($value === '') {
            return '';
        }

        if (preg_match('/[\s#"\']/', $value) === 1) {
            return '"'.addcslashes($value, '\\"').'"';
        }

        return $value;
    }

    /** Apply one environment value to the current process configuration. */
    protected function setEnvironmentValue(string $key, mixed $value): void
    {
        if (is_bool($value)) {
            $stringValue = $value ? 'true' : 'false';
        } else {
            $stringValue = is_scalar($value) || $value instanceof Stringable ? (string) $value : '';
        }

        putenv($key.'='.$stringValue);
        $_ENV[$key] = $stringValue;
        $_SERVER[$key] = $stringValue;
    }

    /** Convert installer input to a boolean using PHP's filter semantics. */
    protected function toBoolean(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOL);
    }
}
