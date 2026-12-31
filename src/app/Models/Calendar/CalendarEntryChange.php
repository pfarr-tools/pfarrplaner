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
 * Append-only Eintrag der Kalender-Änderungshistorie inklusive Tombstones.
 *
 * @property int $id
 * @property string $entry_uuid
 * @property string $source_type
 * @property string $source_id
 * @property string $source_key
 * @property string $change_type
 * @property int $revision
 * @property array<string, mixed>|null $changed_fields
 * @property Carbon $occurred_at
 */
class CalendarEntryChange extends Model
{
    /** Die append-only Historie verwendet ausschließlich `occurred_at`. */
    public $timestamps = false;

    public const TYPE_CREATED = 'created';

    public const TYPE_UPDATED = 'updated';

    public const TYPE_DELETED = 'deleted';

    /** @var list<string> */
    protected $fillable = [
        'entry_uuid',
        'source_type',
        'source_id',
        'source_key',
        'change_type',
        'revision',
        'changed_fields',
        'occurred_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'revision' => 'integer',
        'changed_fields' => 'array',
        'occurred_at' => 'datetime',
    ];
}
