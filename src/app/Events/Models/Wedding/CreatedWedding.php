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

namespace App\Events\Models\Wedding;

use App\Models\People\User;
use App\Models\Rites\Wedding;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Meldet das Anlegen einer Trauung durch einen Benutzer; der Event trägt den auslösenden Benutzer und den neu angelegten Datensatz für nachgelagerte Listener.
 */
class CreatedWedding implements ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    protected User $user;

    protected Wedding $wedding;

    /**
     * Speichert den auslösenden Benutzer und den betroffenen Datensatz, damit Listener darauf zugreifen können.
     *
     * @param  User  $user  Der Benutzer, der das Ereignis ausgelöst hat.
     * @param  Wedding  $wedding  Die Trauung, die vom Ereignis betroffen ist.
     * @return void
     */
    public function __construct(User $user, Wedding $wedding)
    {
        $this->user = $user;
        $this->wedding = $wedding;
    }
}
