<?php

namespace App\Events\Models\Location;

use App\Models\Location;
use App\Models\People\User;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Meldet das Löschen eines Orts durch einen Benutzer; der Event trägt den auslösenden Benutzer und den gelöschten Datensatz für nachgelagerte Listener.
 */
class DeletedLocation implements ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** @var User */
    protected $user;

    /** @var Location */
    protected $location;

    /**
     * Create a new event instance.
     */
    public function __construct(User $user, Location $location)
    {
        $this->user = $user;
        $this->location = $location;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return list<Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('channel-name'),
        ];
    }
}
