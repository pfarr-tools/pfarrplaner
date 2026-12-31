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

namespace App\Events\Models\Funeral;

use App\Models\People\User;
use App\Models\Rites\Funeral;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Meldet das Anlegen einer Bestattung durch einen Benutzer; der Event trägt den auslösenden Benutzer und den neu angelegten Datensatz für nachgelagerte Listener.
 */
class CreatedFuneral implements ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    protected User $user;

    protected Funeral $funeral;

    /**
     * Speichert den auslösenden Benutzer und den betroffenen Datensatz, damit Listener darauf zugreifen können.
     *
     * @param  User  $user  Der Benutzer, der das Ereignis ausgelöst hat.
     * @param  Funeral  $funeral  Die Bestattung, die vom Ereignis betroffen ist.
     * @return void
     */
    public function __construct(User $user, Funeral $funeral)
    {
        $this->user = $user;
        $this->funeral = $funeral;
    }
}
