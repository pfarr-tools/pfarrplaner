<?php

namespace App\Events\Models\Tag;

use App\Models\People\User;
use App\Models\Tag;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Meldet das Löschen einer Kennzeichnung durch einen Benutzer; der Event trägt den auslösenden Benutzer und den gelöschten Datensatz für nachgelagerte Listener.
 */
class DeletedTag implements ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** @var User */
    protected $user;

    /** @var Tag */
    protected $tag;

    /**
     * Create a new event instance.
     */
    public function __construct(User $user, Tag $tag)
    {
        $this->user = $user;
        $this->tag = $tag;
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
