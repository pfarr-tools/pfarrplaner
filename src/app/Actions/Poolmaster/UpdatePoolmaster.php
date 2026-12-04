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

namespace App\Actions\Poolmaster;

use App\Actions\AbstractUpdateAction;
use App\Contracts\Poolmaster\UpdatesPoolmasters;
use App\Events\Models\Poolmaster\UpdatedPoolmaster;
use App\Models\Leave\Poolmaster;
use App\Models\People\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Ändert die Angaben eines Einsatzes als Poolmaster:in.
 *
 * Die Eingaben werden validiert, der Einsatz gespeichert und anschließend ein
 * UpdatedPoolmaster-Ereignis ausgelöst. Die Zielroute wird auf den Monat des
 * Einsatzbeginns gesetzt.
 */
class UpdatePoolmaster extends AbstractUpdateAction implements UpdatesPoolmasters
{
    /** @var Poolmaster|null */
    protected $poolmaster = null;

    /**
     * {@inheritDoc}
     */
    public function redirectTo(): string
    {
        return route('absences.index', $this->poolmaster !== null ? ['year' => Carbon::parse($this->poolmaster->start)->year, 'month' => Carbon::parse($this->poolmaster->start)->month] : null);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, Poolmaster $poolmaster, array $input): Poolmaster
    {
        Gate::forUser($user)->authorize('update', $poolmaster);
        /** @var array<string, mixed> $input Validierte Eingabedaten. */
        $input = Validator::make($input, Poolmaster::$validationRules)->validateWithBag(('updatePool'));
        $poolmaster->update($input);
        $poolmaster->refresh();
        $this->poolmaster = $poolmaster;
        UpdatedPoolmaster::dispatch($user, $poolmaster);
        $this->messages = ['success' => 'Der Einsatz als Poolmaster wurde geändert.'];

        return $poolmaster;
    }
}
