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

namespace App\Events\Models\SeatingSection;

use App\Models\People\User;
use App\Models\Seating\SeatingSection;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Meldet das Anlegen eines Sitzbereichs durch einen Benutzer; der Event trägt den auslösenden Benutzer und den neu angelegten Datensatz für nachgelagerte Listener.
 */
class CreatedSeatingSection implements ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    protected User $user;

    protected SeatingSection $seatingSection;

    /**
     * Speichert den auslösenden Benutzer und den betroffenen Datensatz, damit Listener darauf zugreifen können.
     *
     * @param  User  $user  Der Benutzer, der das Ereignis ausgelöst hat.
     * @param  SeatingSection  $seatingSection  Der Sitzbereich, der vom Ereignis betroffen ist.
     * @return void
     */
    public function __construct(User $user, SeatingSection $seatingSection)
    {
        $this->user = $user;
        $this->seatingSection = $seatingSection;
    }
}
