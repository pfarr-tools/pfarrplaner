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
 * Kalenderspezifischer Sync-Token mit Snapshot-Sequenz und Kontext-Hashes.
 *
 * @property int $id
 * @property string $token
 * @property string $subject_type
 * @property string $subject_id
 * @property int $last_sequence
 * @property string $filter_hash
 * @property string $access_hash
 * @property Carbon|null $expires_at
 */
class CalendarSyncToken extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'token',
        'subject_type',
        'subject_id',
        'last_sequence',
        'filter_hash',
        'access_hash',
        'expires_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'last_sequence' => 'integer',
        'expires_at' => 'datetime',
    ];
}
