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
 *
 *
 * Pfarrplaner is based on the Laravel framework (https://laravel.com).
 * This file may contain code created by Laravel's scaffolding functions.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace App\Mail\Absence;

use App\Models\Leave\Absence;
use App\Models\People\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * E-Mail über einen abgelehnten Abwesenheitsantrag.
 *
 * Zusätzlich zum Antrag wird die ablehnende Person an das Markdown-Template
 * `absences.mail.rejected` übergeben. Der Versand erfolgt über die Warteschlange.
 */
class AbsenceRejected extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** @var Absence */
    protected $absence = null;

    /** @var User */
    protected $author = null;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct(Absence $absence, User $author)
    {
        $this->absence = $absence;
        $this->author = $author;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        Log::debug('AbsenceRejected mailing: build');

        return $this->subject('Antrag abgelehnt')
            ->markdown('absences.mail.rejected', ['absence' => $this->absence, 'author' => $this->author]);
    }
}
