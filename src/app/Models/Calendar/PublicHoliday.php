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
 * Lokal gespeicherter gesetzlicher Feiertag eines Bundeslandes.
 *
 * @property int $id
 * @property string $state
 * @property string $name
 * @property Carbon $date
 * @property string|null $source
 */
class PublicHoliday extends Model
{
    /** @var list<string> */
    protected $fillable = ['state', 'name', 'date', 'source'];

    /** @var array<string, string> */
    protected $casts = ['date' => 'date'];
}
