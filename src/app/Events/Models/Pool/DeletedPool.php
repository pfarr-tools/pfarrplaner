<?php

namespace App\Events\Models\Pool;

use App\Models\Leave\Pool;
use App\Models\People\User;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Meldet das Löschen eines Abwesenheitspools durch einen Benutzer; der Event trägt den auslösenden Benutzer und den gelöschten Datensatz für nachgelagerte Listener.
 */
class DeletedPool implements ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** @var User */
    protected $user;

    /** @var Pool */
    protected $pool;

    /**
     * Create a new event instance.
     */
    public function __construct(User $user, Pool $pool)
    {
        $this->user = $user;
        $this->pool = $pool;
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
