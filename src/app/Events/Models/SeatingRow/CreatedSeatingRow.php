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

namespace App\Events\Models\SeatingRow;

use App\Models\People\User;
use App\Models\Seating\SeatingRow;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Meldet das Anlegen einer Sitzreihe durch einen Benutzer; der Event trägt den auslösenden Benutzer und den neu angelegten Datensatz für nachgelagerte Listener.
 */
class CreatedSeatingRow implements ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    protected User $user;

    protected SeatingRow $seatingRow;

    /**
     * Speichert den auslösenden Benutzer und den betroffenen Datensatz, damit Listener darauf zugreifen können.
     *
     * @param  User  $user  Der Benutzer, der das Ereignis ausgelöst hat.
     * @param  SeatingRow  $seatingRow  Die Sitzreihe, die vom Ereignis betroffen ist.
     * @return void
     */
    public function __construct(User $user, SeatingRow $seatingRow)
    {
        $this->user = $user;
        $this->seatingRow = $seatingRow;
    }
}
