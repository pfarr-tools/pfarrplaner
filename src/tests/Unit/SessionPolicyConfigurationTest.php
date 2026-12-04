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

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Prüft die sicheren Standardwerte und die Grenzen der Sitzungsrichtlinie.
 */
final class SessionPolicyConfigurationTest extends TestCase
{
    /** Die Standardwerte begrenzen absolute Dauer, Parallelsitzungen und Bestätigungsfenster. */
    public function test_policy_defaults_are_reasonable(): void
    {
        /** @var array<string, mixed> $configuration */
        $configuration = require base_path('config/session.php');

        self::assertSame(480, $configuration['absolute_lifetime']);
        self::assertSame(3, $configuration['max_concurrent_sessions']);
        self::assertSame(10, $configuration['reauthentication_window']);
    }

    /** Gültige Umweltwerte werden übernommen, ungültige fallen auf den Standard zurück. */
    public function test_environment_values_are_validated(): void
    {
        self::assertSame(120, $this->configuredValue('SESSION_ABSOLUTE_LIFETIME', '120', 'absolute_lifetime'));
        self::assertSame(480, $this->configuredValue('SESSION_ABSOLUTE_LIFETIME', '0', 'absolute_lifetime'));
        self::assertSame(480, $this->configuredValue('SESSION_ABSOLUTE_LIFETIME', '-5', 'absolute_lifetime'));
        self::assertSame(480, $this->configuredValue('SESSION_ABSOLUTE_LIFETIME', 'unbegrenzt', 'absolute_lifetime'));
        self::assertSame(10080, $this->configuredValue('SESSION_ABSOLUTE_LIFETIME', '10080', 'absolute_lifetime'));

        self::assertSame(1, $this->configuredValue('SESSION_MAX_CONCURRENT_SESSIONS', '1', 'max_concurrent_sessions'));
        self::assertSame(3, $this->configuredValue('SESSION_MAX_CONCURRENT_SESSIONS', '99', 'max_concurrent_sessions'));

        self::assertSame(5, $this->configuredValue('SESSION_REAUTHENTICATION_WINDOW', '5', 'reauthentication_window'));
        self::assertSame(10, $this->configuredValue('SESSION_REAUTHENTICATION_WINDOW', 'x', 'reauthentication_window'));
    }

    /**
     * Lädt die Sitzungskonfiguration mit einem temporären Umweltwert.
     *
     * @param  string  $key  Name der Umweltvariablen.
     * @param  string  $value  Temporärer Wert.
     * @param  string  $configKey  Name des Konfigurationsschlüssels.
     * @return mixed Konfigurierter Wert aus der geladenen Datei.
     */
    private function configuredValue(string $key, string $value, string $configKey): mixed
    {
        $original = [
            'env_exists' => array_key_exists($key, $_ENV),
            'env_value' => $_ENV[$key] ?? null,
            'server_exists' => array_key_exists($key, $_SERVER),
            'server_value' => $_SERVER[$key] ?? null,
            'process_value' => getenv($key),
        ];

        try {
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
            putenv($key.'='.$value);
            /** @var array<string, mixed> $configuration */
            $configuration = require base_path('config/session.php');

            return $configuration[$configKey];
        } finally {
            if ($original['env_exists']) {
                $_ENV[$key] = $original['env_value'];
            } else {
                unset($_ENV[$key]);
            }
            if ($original['server_exists']) {
                $_SERVER[$key] = $original['server_value'];
            } else {
                unset($_SERVER[$key]);
            }
            if ($original['process_value'] === false) {
                putenv($key);
            } else {
                putenv($key.'='.$original['process_value']);
            }
        }
    }
}
