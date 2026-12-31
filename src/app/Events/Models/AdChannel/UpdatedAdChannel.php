<?php

namespace App\Events\Models\AdChannel;

use App\Models\Ads\AdChannel;
use App\Models\People\User;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Meldet die Änderung eines Werbekanals durch einen Benutzer; der Event trägt den auslösenden Benutzer und den geänderten Datensatz für nachgelagerte Listener.
 */
class UpdatedAdChannel implements ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** @var User */
    protected $user;

    /** @var AdChannel */
    protected $adChannel;

    /**
     * Create a new event instance.
     */
    public function __construct(User $user, AdChannel $adChannel)
    {
        $this->user = $user;
        $this->adChannel = $adChannel;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return list<Channel> Kanäle, auf denen das Ereignis gesendet wird.
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('channel-name'),
        ];
    }
}
