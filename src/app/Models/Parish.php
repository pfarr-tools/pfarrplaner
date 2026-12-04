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

namespace App\Models;

use App\Contracts\StreetRange\CreatesStreetRanges;
use App\Contracts\StreetRange\DeletesStreetRanges;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Places\StreetRange;
use App\Traits\HasCityScopes;
use Database\Factories\ParishFactory;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Class Parish
 */
class Parish extends AbstractModel
{
    /** @use HasFactory<ParishFactory> */
    use HasCityScopes, HasFactory;

    protected static string $prefix = 'pfarramt';

    protected static string $prefixPlural = 'pfarraemter';

    public static array $exceptRoutes = ['web' => ['show'], 'api' => ['show']];

    public static array $validationRules = [
        'city_id' => 'required|int|exists:cities,id',
        'name' => 'required|string',
        'code' => 'required|string',
        'congregation_name' => 'nullable|string',
        'congregation_url' => 'nullable|string',
        'address' => 'nullable|string',
        'zip' => 'nullable|zip',
        'city' => 'nullable|string',
        'phone' => 'nullable|phone_number',
        'email' => 'nullable|email',
        'assistant' => 'nullable|string',
        'opening_hours' => 'nullable|string',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'code',
        'city_id',
        'address',
        'zip',
        'city',
        'phone',
        'email',
        'congregation_name',
        'congregation_url',
        'assistant',
        'opening_hours',
    ];

    /**
     * @return BelongsTo<City, $this>
     */
    public function owningCity()
    {
        return $this->belongsTo(City::class, 'city_id');
    }

    /**
     * @return HasMany<StreetRange, $this>
     */
    public function streetRanges()
    {
        return $this->hasMany(StreetRange::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users()
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * @return int
     *
     * @throws Exception
     */
    public function importStreetsFromCSV(User $user, string $csv)
    {
        foreach ($this->streetRanges as $streetRange) {
            /** @var DeletesStreetRanges $deleter */
            $deleter = app(StreetRange::getContractName('delete'));
            /** @var StreetRange $streetRange */
            $deleter->delete($user, $streetRange);
        }

        $ctr = 0;

        $records = [];
        foreach (explode("\r\n", $csv) as $line) {
            $records[] = str_getcsv($line, ';');
        }
        unset($records[0]);
        array_walk(
            $records,
            function (array &$record) use (&$ctr, $user) {
                if (($record[4] ?? '') === $this->code) {
                    $record[5] = array_pad(explode(' bis ', (is_string($record[5] ?? null) ? $record[5] : ''), 2), 2, '');
                    $record[6] = array_pad(explode(' bis ', (is_string($record[6] ?? null) ? $record[6] : ''), 2), 2, '');
                    /** @var CreatesStreetRanges $creator */
                    $creator = app(StreetRange::getContractName('create'));
                    $creator->create($user, $this, [
                        'parish_id' => $this->id,
                        'name' => $record[0],
                        'odd_start' => $record[5][0],
                        'odd_end' => $record[5][1],
                        'even_start' => $record[6][0],
                        'even_end' => $record[6][1],
                    ]);
                    $ctr++;
                }
            }
        );

        return $ctr;
    }

    /**
     * @param  string  $street
     * @param  int  $number
     * @param  Builder<static>  $query  Query being filtered.
     * @return mixed
     */
    public function scopeByAddress(Builder $query, $street, $number)
    {
        // if (!is_int($city)) $city = $city->id;

        return $this->whereHas(
            'streetRanges',
            function (Builder $query2) use ($street, $number) {
                $query2->where('name', $street);
                if (($number % 2) == 0) {
                    $query2->where('even_start', '<=', $number)
                        ->where('even_end', '>=', $number);
                } else {
                    $query2->where('odd_start', '<=', $number)
                        ->where('odd_end', '>=', $number);
                }
            }
        );
    }
}
