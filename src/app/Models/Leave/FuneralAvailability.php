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

namespace App\Models\Leave;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Manuell gespeicherte Beerdigungsverfügbarkeit für einen Tag nach Abwesenheit.
 *
 * Automatische Konflikte durch Abwesenheiten und Gottesdienste werden bewusst
 * nicht in diesem Modell persistiert.
 *
 * @property int $id
 * @property int $absence_id
 * @property string $date
 * @property bool $morning_available
 * @property bool $local_standard_available
 * @property bool $afternoon_available
 */
class FuneralAvailability extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'absence_id',
        'date',
        'morning_available',
        'local_standard_available',
        'afternoon_available',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'date' => 'date:Y-m-d',
        'morning_available' => 'boolean',
        'local_standard_available' => 'boolean',
        'afternoon_available' => 'boolean',
    ];

    /**
     * Liefert die zugehörige Abwesenheit.
     *
     * @return BelongsTo<Absence, $this> Zugehörige Abwesenheit.
     */
    public function absence(): BelongsTo
    {
        return $this->belongsTo(Absence::class);
    }
}
