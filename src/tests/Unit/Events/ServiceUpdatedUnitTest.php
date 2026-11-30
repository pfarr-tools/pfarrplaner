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

use App\Events\ServiceUpdated;
use App\Models\People\User;
use App\Models\Service;
use App\Models\Streaming\Broadcast;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\Pivot;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Covers optional YouTube broadcasts during service updates.
 */
class ServiceUpdatedUnitTest extends TestCase
{
    /**
     * Empty participant collection in the shape expected by the event.
     *
     * @return EloquentCollection<int, User&object{pivot: Pivot&object{category: string}}>
     */
    private function emptyParticipants(): EloquentCollection
    {
        /** @var EloquentCollection<int, User&object{pivot: Pivot&object{category: string}}> $participants */
        $participants = new EloquentCollection;

        return $participants;
    }

    /**
     * A missing YouTube broadcast does not interrupt the service update event.
     */
    public function test_missing_broadcast_is_ignored(): void
    {
        $event = new ServiceUpdated(new Service, $this->emptyParticipants());
        $method = new ReflectionMethod($event, 'updateBroadcastIfAvailable');
        $method->setAccessible(true);

        $this->assertNull($method->invoke($event, null));
    }

    /**
     * An available YouTube broadcast is still updated.
     */
    public function test_available_broadcast_is_updated(): void
    {
        $event = new ServiceUpdated(new Service, $this->emptyParticipants());
        $broadcast = $this->createMock(Broadcast::class);
        $broadcast->expects($this->once())->method('update');
        $method = new ReflectionMethod($event, 'updateBroadcastIfAvailable');
        $method->setAccessible(true);

        $method->invoke($event, $broadcast);
    }
}
