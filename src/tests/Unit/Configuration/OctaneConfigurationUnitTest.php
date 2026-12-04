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

namespace Tests\Unit\Configuration;

use Laravel\Octane\Contracts\OperationTerminated;
use Laravel\Octane\Events\RequestReceived;
use Laravel\Octane\Events\TaskReceived;
use Laravel\Octane\Listeners\FlushOnce;
use Laravel\Octane\Listeners\FlushTemporaryContainerInstances;
use Laravel\Octane\Octane;
use Tests\TestCase;

/**
 * Prüft den Konfigurationsvertrag des Long-Running-Servers.
 */
class OctaneConfigurationUnitTest extends TestCase
{
    /**
     * Liefert die Octane-Konfiguration der Anwendung.
     *
     * @return array{server: string, trust_proxies: string, listeners: array<class-string, list<class-string>>} Octane-Konfiguration.
     */
    private function octaneConfig(): array
    {
        /** @var array{server: string, trust_proxies: string, listeners: array<class-string, list<class-string>>} $config */
        $config = require base_path('config/octane.php');

        return $config;
    }

    /**
     * Ohne explizite Umgebung wird Swoole als Server verwendet.
     */
    public function test_swoole_is_the_default_server(): void
    {
        $config = $this->octaneConfig();

        if (getenv('OCTANE_SERVER') !== false) {
            $this->markTestSkipped('OCTANE_SERVER ist explizit gesetzt.');
        }

        $this->assertSame('swoole', $config['server']);
    }

    /**
     * Die Trust-Proxy-Liste bleibt ein String, damit Wildcards funktionieren.
     */
    public function test_trust_proxies_stays_a_string_for_wildcard_support(): void
    {
        $config = $this->octaneConfig();

        $this->assertIsString($config['trust_proxies']);
        $this->assertSame('*', $config['trust_proxies']);
    }

    /**
     * Der State-Reset ist für Requests und Tasks aktiviert.
     */
    public function test_state_reset_listeners_are_registered_for_requests_and_tasks(): void
    {
        $listeners = $this->octaneConfig()['listeners'];

        foreach ([RequestReceived::class, TaskReceived::class] as $event) {
            $this->assertArrayHasKey($event, $listeners);
            $this->assertNotEmpty($listeners[$event]);
        }
    }

    /**
     * Die vom Framework bereitgestellten Reset-Listener sind Teil der Konfiguration.
     */
    public function test_default_state_reset_listeners_are_included(): void
    {
        $listeners = $this->octaneConfig()['listeners'][RequestReceived::class];

        foreach (Octane::prepareApplicationForNextOperation() as $listener) {
            $this->assertContains($listener, $listeners);
        }
        foreach (Octane::prepareApplicationForNextRequest() as $listener) {
            $this->assertContains($listener, $listeners);
        }
    }

    /**
     * Nach einem Vorgang werden temporäre Container-Instanzen zurückgesetzt.
     */
    public function test_temporary_instances_are_flushed_after_operations(): void
    {
        $listeners = $this->octaneConfig()['listeners'];

        $this->assertContains(FlushTemporaryContainerInstances::class, $listeners[OperationTerminated::class] ?? []);
        $this->assertContains(FlushOnce::class, $listeners[OperationTerminated::class] ?? []);
    }
}
