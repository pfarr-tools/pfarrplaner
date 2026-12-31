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
 * Lokal gespeicherter, regionaler Schulferienzeitraum inklusive erstem und letztem Ferientag.
 *
 * @property int $id
 * @property string $state
 * @property string $name
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property string|null $source
 */
class SchoolHolidayPeriod extends Model
{
    /** @var list<string> */
    protected $fillable = ['state', 'name', 'starts_on', 'ends_on', 'source'];

    /** @var array<string, string> */
    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date'];
}
