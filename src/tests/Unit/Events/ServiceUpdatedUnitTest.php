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

namespace Tests\Unit\Events;

use App\Integrations\Youtube\ServiceUpdatedListener;
use App\Models\Streaming\Broadcast;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Covers optional YouTube broadcasts after service updates.
 */
class ServiceUpdatedUnitTest extends TestCase
{
    /**
     * A missing YouTube broadcast does not interrupt the service update event.
     */
    public function test_missing_broadcast_is_ignored(): void
    {
        $listener = new ServiceUpdatedListener;
        $method = new ReflectionMethod($listener, 'updateBroadcastIfAvailable');
        $method->setAccessible(true);

        $this->assertNull($method->invoke($listener, null));
    }

    /**
     * An available YouTube broadcast is still updated.
     */
    public function test_available_broadcast_is_updated(): void
    {
        $listener = new ServiceUpdatedListener;
        $broadcast = $this->createMock(Broadcast::class);
        $broadcast->expects($this->once())->method('update');
        $method = new ReflectionMethod($listener, 'updateBroadcastIfAvailable');
        $method->setAccessible(true);

        $method->invoke($listener, $broadcast);
    }
}
