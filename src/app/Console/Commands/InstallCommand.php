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

namespace App\Console\Commands;

use App\Services\FirstRunInstallerService;
use Database\Seeders\RoleSeeder;
use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Str;

/**
 * Installiert Pfarrplaner für die erste Inbetriebnahme.
 *
 * Der Befehl erfragt die Konfigurationswerte, schreibt die Umgebungsdatei,
 * führt Migrationen und Rollen-Seeder aus und legt den ersten
 * Super-Administrator an. Vorhandene Umgebungsdateien werden nur mit
 * --force oder nach Rückfrage überschrieben.
 */
class InstallCommand extends Command
{
    protected $signature = 'pfarrplaner:install
        {--force : Vorhandene .env-Datei ohne Rueckfrage ersetzen}
        {--env-file=.env : Ziel-Datei fuer die Umgebungsvariablen}
        {--show-env : Generierte .env nach dem Schreiben ausgeben}
        {--app-name= : Anwendungsname}
        {--app-url= : Vollstaendige URL der Instanz}
        {--app-env= : APP_ENV, zum Beispiel production oder local}
        {--app-debug= : true oder false}
        {--db-connection= : sqlite, mysql, pgsql oder sqlsrv}
        {--db-host= : Datenbank-Host}
        {--db-port= : Datenbank-Port}
        {--db-database= : Datenbankname oder sqlite-Datei}
        {--db-username= : Datenbank-Benutzer}
        {--db-password= : Datenbank-Passwort}
        {--db-socket= : Datenbank-Socket fuer MySQL}
        {--admin-title= : Titel des ersten Super-Admins}
        {--admin-first-name= : Vorname des ersten Super-Admins}
        {--admin-last-name= : Nachname des ersten Super-Admins}
        {--admin-email= : E-Mail-Adresse des ersten Super-Admins}
        {--mail-from-address= : Absenderadresse fuer Systemmails}
        {--mail-from-name= : Anzeigename fuer Systemmails}';

    protected $description = 'Installiere Pfarrplaner fuer die erste Inbetriebnahme';

    /**
     * Create the installation command with its configuration service.
     *
     * @param  FirstRunInstallerService  $installer  Service that prepares and persists installation settings.
     */
    public function __construct(protected FirstRunInstallerService $installer)
    {
        parent::__construct();
    }

    /**
     * Run the interactive installation and initialize the configured database.
     *
     * @return int Command exit status.
     */
    public function handle(): int
    {
        $templatePath = base_path('.env.example');
        $envPath = $this->resolveEnvironmentPath((string) $this->option('env-file'));

        if (! file_exists($templatePath)) {
            $this->components->error('Die Vorlage .env.example wurde nicht gefunden.');

            return Command::FAILURE;
        }

        if (file_exists($envPath) && ! $this->option('force')) {
            if (! $this->confirm('.env ist bereits vorhanden. Soll sie ueberschrieben werden?', false)) {
                $this->components->warn('Installation abgebrochen.');

                return Command::INVALID;
            }
        }

        $template = file_get_contents($templatePath);
        if ($template === false) {
            $this->components->error('Die Vorlage .env.example konnte nicht gelesen werden.');

            return Command::FAILURE;
        }
        $defaults = $this->extractDefaults($template);
        $values = $this->collectEnvironmentValues($defaults);
        /** @var string $administratorEmail */
        $administratorEmail = $values['APP_ADMINISTRATOR'];
        $adminData = $this->collectAdminData($administratorEmail);
        $environment = $this->installer->buildEnvironmentFile($template, $values);

        $this->line('');
        $this->line('Schreibe Konfiguration nach '.$envPath);

        if (! $this->installer->writeEnvironmentFile($envPath, $environment)) {
            $this->components->error('Die .env-Datei konnte nicht geschrieben werden.');
            $this->line('Bitte folgenden Inhalt manuell nach '.$envPath.' kopieren und den Befehl danach erneut ausfuehren:');
            $this->newLine();
            $this->line($environment);

            return Command::FAILURE;
        }

        if ($this->option('show-env')) {
            $this->newLine();
            $this->line($environment);
        }

        $this->installer->applyRuntimeConfiguration($values);

        if ($values['DB_CONNECTION'] === 'sqlite') {
            /** @var string $databasePath */
            $databasePath = $values['DB_DATABASE'];
            $this->installer->ensureSqliteDatabaseExists($databasePath);
        }

        $this->components->info('Migrationen werden jetzt mit der konfigurierten Datenbank ausgefuehrt.');
        if ($this->call('migrate', ['--force' => true]) !== Command::SUCCESS) {
            return Command::FAILURE;
        }

        if ($this->call('db:seed', ['--class' => RoleSeeder::class, '--force' => true]) !== Command::SUCCESS) {
            return Command::FAILURE;
        }

        $user = $this->installer->createOrUpdateAdminUser($adminData);

        $this->newLine();
        $this->components->info('Installation abgeschlossen.');
        $this->line('Admin-Benutzer: '.($user->email ?? ''));
        $this->line('Rolle: Super-Administrator:in');
        $this->line('Konfiguration: '.$envPath);

        return Command::SUCCESS;
    }

    /**
     * Collect the initial super-administrator's profile values.
     *
     * @param  string  $administratorEmail  Email address assigned to the administrator.
     * @return array{title: string, first_name: string, last_name: string, email: string} Administrator profile.
     */
    protected function collectAdminData(string $administratorEmail): array
    {
        $firstName = $this->askRequiredOption('admin-first-name', 'Vorname des ersten Super-Admins');
        $lastName = $this->askRequiredOption('admin-last-name', 'Nachname des ersten Super-Admins');
        $email = $administratorEmail;
        $title = $this->askOption('admin-title', 'Titel des ersten Super-Admins', '');

        return [
            'title' => $title,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email,
        ];
    }

    /**
     * Collect application and mail settings, including the selected database configuration.
     *
     * @param  array<string, string>  $defaults  Values parsed from the environment template.
     * @return array<string, mixed> Complete environment values for installation.
     */
    protected function collectEnvironmentValues(array $defaults): array
    {
        $appName = $this->askRequiredOption('app-name', 'Anwendungsname', $defaults['APP_NAME'] ?? 'Pfarrplaner');
        $appEnv = $this->askChoiceOption('app-env', 'Anwendungsumgebung', ['production', 'local'], $defaults['APP_ENV'] ?? 'production');
        $appUrl = $this->askRequiredOption('app-url', 'Vollstaendige URL der Instanz', $defaults['APP_URL'] ?? 'http://localhost');
        $appDebug = $this->askBooleanOption('app-debug', 'Debug-Modus aktivieren?', $appEnv !== 'production');
        $dbConnection = $this->askChoiceOption('db-connection', 'Datenbanktyp', ['mysql', 'sqlite', 'pgsql', 'sqlsrv'], $defaults['DB_CONNECTION'] ?? 'mysql');
        $databaseValues = $this->collectDatabaseValues($dbConnection, $defaults);
        $mailFromAddress = $this->askRequiredOption('mail-from-address', 'Absenderadresse fuer Systemmails', $defaults['MAIL_FROM_ADDRESS'] ?? $this->defaultMailFromAddress($appUrl));
        $mailFromName = $this->askRequiredOption('mail-from-name', 'Anzeigename fuer Systemmails', $defaults['MAIL_FROM_NAME'] ?? $appName);
        $administratorEmail = $this->askRequiredOption('admin-email', 'E-Mail-Adresse fuer APP_ADMINISTRATOR', $defaults['APP_ADMINISTRATOR'] ?? $mailFromAddress);
        $appCipher = config('app.cipher');
        $databaseCipher = config('database.cipher');

        return array_merge([
            'APP_NAME' => $appName,
            'APP_ENV' => $appEnv,
            'APP_KEY' => $this->generateKey(is_string($appCipher) ? $appCipher : 'AES-256-CBC'),
            'APP_DEBUG' => $appDebug,
            'APP_URL' => $appUrl,
            'TOKEN_SALT' => Str::random(64),
            'APP_ADMINISTRATOR' => $administratorEmail,
            'MAIL_FROM_ADDRESS' => $mailFromAddress,
            'MAIL_FROM_NAME' => $mailFromName,
            'DATABASE_KEY' => $this->generateKey(is_string($databaseCipher) ? $databaseCipher : 'AES-256-CBC'),
        ], $databaseValues);
    }

    /**
     * Collect the settings required by the selected database connection.
     *
     * @param  string  $connection  Selected database connection name.
     * @param  array<string, string>  $defaults  Values parsed from the environment template.
     * @return array<string, string> Database environment values.
     */
    protected function collectDatabaseValues(string $connection, array $defaults): array
    {
        if ($connection === 'sqlite') {
            return [
                'DB_CONNECTION' => 'sqlite',
                'DB_DATABASE' => $this->askRequiredOption('db-database', 'Pfad zur SQLite-Datei', $defaults['DB_DATABASE'] ?? database_path('database.sqlite')),
            ];
        }

        $defaultPort = match ($connection) {
            'pgsql' => $defaults['DB_PORT'] ?? '5432',
            'sqlsrv' => $defaults['DB_PORT'] ?? '1433',
            default => $defaults['DB_PORT'] ?? '3306',
        };

        return [
            'DB_CONNECTION' => $connection,
            'DB_HOST' => $this->askRequiredOption('db-host', 'Datenbank-Host', $defaults['DB_HOST'] ?? '127.0.0.1'),
            'DB_PORT' => $this->askRequiredOption('db-port', 'Datenbank-Port', $defaultPort),
            'DB_DATABASE' => $this->askRequiredOption('db-database', 'Datenbankname', $defaults['DB_DATABASE'] ?? 'pfarrplaner'),
            'DB_USERNAME' => $this->askRequiredOption('db-username', 'Datenbank-Benutzer', $defaults['DB_USERNAME'] ?? 'pfarrplaner'),
            'DB_PASSWORD' => $this->askOption('db-password', 'Datenbank-Passwort', $defaults['DB_PASSWORD'] ?? ''),
            'DB_SOCKET' => $connection === 'mysql'
                ? $this->askOption('db-socket', 'MySQL-Socket (optional)', $defaults['DB_SOCKET'] ?? '')
                : '',
        ];
    }

    /**
     * Generate an application encryption key for the given cipher.
     *
     * @param  string  $cipher  Cipher configured for the key.
     * @return string Base64-encoded encryption key.
     */
    protected function generateKey(string $cipher): string
    {
        return 'base64:'.base64_encode(Encrypter::generateKey($cipher));
    }

    /**
     * Resolve an optional command-line value or ask for it interactively.
     *
     * @param  string  $option  Option name.
     * @param  string  $question  Prompt shown in interactive mode.
     * @param  string  $default  Value used when no answer is provided.
     * @return string Resolved option value.
     */
    protected function askOption(string $option, string $question, string $default = ''): string
    {
        $value = $this->option($option);

        if (is_string($value) && $value !== '') {
            return $value;
        }

        if (! $this->input->isInteractive()) {
            return $default;
        }

        $answer = $this->ask($question, $default);

        return is_scalar($answer) ? (string) $answer : $default;
    }

    /**
     * Resolve a required option, repeating the prompt until a value is supplied.
     *
     * @param  string  $option  Option name.
     * @param  string  $question  Prompt shown in interactive mode.
     * @param  string  $default  Initial value used when no answer is provided.
     * @return string Non-empty resolved option value.
     */
    protected function askRequiredOption(string $option, string $question, string $default = ''): string
    {
        do {
            $value = trim($this->askOption($option, $question, $default));

            if ($value !== '') {
                return $value;
            }

            $this->components->warn('Dieser Wert wird benoetigt.');
            $default = '';
        } while ($this->input->isInteractive());

        throw new \RuntimeException('Fehlende Pflichtangabe fuer --'.$option.'.');
    }

    /**
     * Resolve an option constrained to a list of allowed choices.
     *
     * @param  string  $option  Option name.
     * @param  string  $question  Prompt shown in interactive mode.
     * @param  array<int, string>  $choices  Allowed values.
     * @param  string  $default  Value used when no answer is provided.
     * @return string Selected choice.
     */
    protected function askChoiceOption(string $option, string $question, array $choices, string $default): string
    {
        $value = $this->option($option);

        if (is_string($value) && in_array($value, $choices, true)) {
            return $value;
        }

        if (! $this->input->isInteractive()) {
            return $default;
        }

        $answer = $this->choice($question, $choices, $default);
        if (is_array($answer)) {
            $selected = $answer[0] ?? null;

            return is_string($selected) ? $selected : $default;
        }

        return $answer;
    }

    /**
     * Resolve a boolean option from input or an interactive confirmation.
     *
     * @param  string  $option  Option name.
     * @param  string  $question  Prompt shown in interactive mode.
     * @param  bool  $default  Value used when no answer is provided.
     * @return bool Resolved boolean value.
     */
    protected function askBooleanOption(string $option, string $question, bool $default): bool
    {
        $value = $this->option($option);

        if (is_string($value) && $value !== '') {
            return filter_var($value, FILTER_VALIDATE_BOOL);
        }

        if (! $this->input->isInteractive()) {
            return $default;
        }

        return $this->confirm($question, $default);
    }

    /**
     * Build a default sender address from the configured application URL.
     *
     * @param  string  $appUrl  Public base URL of the application.
     * @return string Default sender email address.
     */
    protected function defaultMailFromAddress(string $appUrl): string
    {
        $host = parse_url($appUrl, PHP_URL_HOST);

        if ($host === false || $host === null || $host === '') {
            return 'noreply@example.com';
        }

        return 'noreply@'.(preg_replace('/^www\./', '', $host) ?? $host);
    }

    /**
     * Resolve an absolute or application-relative environment file path.
     *
     * @param  string  $path  Configured environment file path.
     * @return string Absolute path to the environment file.
     */
    protected function resolveEnvironmentPath(string $path): string
    {
        if (Str::startsWith($path, DIRECTORY_SEPARATOR)) {
            return $path;
        }

        return base_path($path);
    }

    /**
     * Parse simple key-value defaults from an environment template.
     *
     * @param  string  $template  Environment template contents.
     * @return array<string, string> Parsed default values.
     */
    protected function extractDefaults(string $template): array
    {
        $defaults = [];

        foreach (preg_split('/\r\n|\r|\n/', $template) ?: [] as $line) {
            if ($line === '' || Str::startsWith(trim($line), '#') || ! str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $defaults[$key] = trim($value, " \t\n\r\0\x0B\"");
        }

        return $defaults;
    }
}
