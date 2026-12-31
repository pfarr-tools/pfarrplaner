<?php

namespace App\Events\Models\Poolmaster;

use App\Models\Leave\Poolmaster;
use App\Models\People\User;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Meldet die Änderung eines Poolverwalters durch einen Benutzer; der Event trägt den auslösenden Benutzer und den geänderten Datensatz für nachgelagerte Listener.
 */
class UpdatedPoolmaster implements ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** @var User */
    protected $user;

    /** @var Poolmaster */
    protected $poolmaster;

    /**
     * Speichert den auslösenden Benutzer und den betroffenen Datensatz, damit Listener darauf zugreifen können.
     *
     * @param  User  $user  Der Benutzer, der das Ereignis ausgelöst hat.
     * @param  Poolmaster  $poolmaster  Der Poolverwalter, der vom Ereignis betroffen ist.
     * @return void
     */
    public function __construct(User $user, Poolmaster $poolmaster)
    {
        $this->user = $user;
        $this->poolmaster = $poolmaster;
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
