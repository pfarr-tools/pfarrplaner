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

use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dauerhafte individuelle Ausnahme einer Terminserie.
 *
 * @property int $id
 * @property int $service_id
 * @property Carbon $original_starts_at
 * @property Carbon|null $original_ends_at
 * @property string $kind
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property array<string, mixed>|null $overrides
 * @property string|null $note
 */
class ServiceRecurrenceException extends Model
{
    public const KIND_CANCEL = 'cancel';

    public const KIND_MOVE = 'move';

    public const KIND_OVERRIDE = 'override';

    public const KIND_ADD = 'add';

    /** @var list<string> */
    protected $fillable = [
        'service_id',
        'original_starts_at',
        'original_ends_at',
        'kind',
        'starts_at',
        'ends_at',
        'overrides',
        'note',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'original_starts_at' => 'datetime',
        'original_ends_at' => 'datetime',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'overrides' => 'array',
    ];

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
