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
 * Nachweis, dass Ferien- oder Feiertagsdaten für ein Bundesland und Jahr vollständig lokal vorliegen.
 *
 * @property int $id
 * @property string $state
 * @property int $year
 * @property string $kind
 * @property string|null $source
 * @property Carbon|null $imported_at
 */
class CalendarHolidayCoverage extends Model
{
    /** @var list<string> */
    protected $fillable = ['state', 'year', 'kind', 'source', 'imported_at'];

    /** @var array<string, string> */
    protected $casts = ['year' => 'integer', 'imported_at' => 'datetime'];
}
