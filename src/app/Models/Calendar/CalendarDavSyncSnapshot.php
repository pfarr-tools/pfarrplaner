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

namespace App\Models\Calendar;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Persistierter Objekt-Snapshot für inkrementelle CalDAV-Synchronisation.
 *
 * @property int $id
 * @property string $token
 * @property int $user_id
 * @property int $calendar_connection_id
 * @property array<string, string> $snapshot
 * @property Carbon|null $expires_at
 */
class CalendarDavSyncSnapshot extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'token',
        'user_id',
        'calendar_connection_id',
        'snapshot',
        'expires_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'snapshot' => 'array',
        'expires_at' => 'datetime',
    ];
}
