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

namespace App\Models;

use App\Models\People\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Unveränderlicher Eintrag der fachlichen Entscheidungs- und StatusHistorie.
 *
 * @property int $id
 * @property string $subject_type
 * @property string $subject_id
 * @property int|null $actor_id
 * @property string $decision
 * @property string|null $previous_state
 * @property string|null $new_state
 * @property string|null $reason
 * @property array<string, mixed>|null $context
 * @property CarbonInterface $occurred_at
 */
class DomainHistoryEntry extends Model
{
    /** @var bool */
    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'subject_type',
        'subject_id',
        'actor_id',
        'decision',
        'previous_state',
        'new_state',
        'reason',
        'context',
        'occurred_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'context' => 'array',
        'occurred_at' => 'datetime',
    ];

    /**
     * Verhindert nachträgliche Änderungen an Historieneinträgen.
     */
    protected static function booted(): void
    {
        static::updating([self::class, 'rejectUpdate']);
        static::deleting([self::class, 'rejectDelete']);
    }

    /**
     * Liefert die handelnde Person des Historieneintrags.
     *
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * Wirft bei jedem Aktualisierungsversuch eine fachliche Ausnahme.
     */
    public static function rejectUpdate(): never
    {
        throw new LogicException('Fachliche Historieneinträge sind unveränderlich.');
    }

    /**
     * Wirft bei jedem Löschversuch über das Modell eine fachliche Ausnahme.
     */
    public static function rejectDelete(): never
    {
        throw new LogicException('Fachliche Historieneinträge werden nur über die Aufbewahrung entfernt.');
    }
}
