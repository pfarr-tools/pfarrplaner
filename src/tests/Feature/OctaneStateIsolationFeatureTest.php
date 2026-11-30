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

namespace Tests\Feature;

use Illuminate\Http\Request;
use Laravel\Octane\Events\RequestReceived;
use Laravel\Octane\Listeners\GiveNewRequestInstanceToApplication;
use Tests\TestCase;

/**
 * Prüft den State-Reset zwischen Requests im selben Application-Objekt.
 */
class OctaneStateIsolationFeatureTest extends TestCase
{
    /**
     * Der Request-Binding wird mit jedem neuen Request ausgetauscht.
     */
    public function test_request_binding_is_replaced_for_each_request(): void
    {
        $firstRequest = Request::create('/erster');
        $secondRequest = Request::create('/zweiter');

        $listener = new GiveNewRequestInstanceToApplication;
        $listener->handle(new RequestReceived($this->app, $this->app, $firstRequest));
        $this->assertSame($firstRequest, $this->app->make('request'));

        $listener->handle(new RequestReceived($this->app, $this->app, $secondRequest));
        $this->assertSame($secondRequest, $this->app->make('request'));
    }

    /**
     * Aufeinanderfolgende Requests im selben Prozess sehen keinen fremden Request-Pfad mehr.
     */
    public function test_request_state_does_not_leak_between_operations(): void
    {
        $listener = new GiveNewRequestInstanceToApplication;

        foreach (['/kalender', '/admin'] as $uri) {
            $request = Request::create($uri);
            $listener->handle(new RequestReceived($this->app, $this->app, $request));

            $this->assertSame($uri, $this->app->make('request')->getRequestUri());
        }
    }
}
