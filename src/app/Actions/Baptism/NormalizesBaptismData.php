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

namespace App\Actions\Baptism;

use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Validation\ValidationException;

trait NormalizesBaptismData
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function prepareInputForValidation(array $input): array
    {
        if (isset($input['service']) && ! isset($input['service_id'])) {
            $input['service_id'] = $input['service'];
        }

        if (! isset($input['city_id']) && ! empty($input['service_id']) && is_scalar($input['service_id'])) {
            $service = Service::find((int) $input['service_id']);
            if ($service !== null) {
                $input['city_id'] = $service->city_id;
            }
        }

        $input['candidate_address'] ??= '';
        $input['candidate_zip'] ??= '';
        $input['candidate_city'] ??= '';
        $input['candidate_phone'] ??= '';
        $input['candidate_email'] ??= '';
        $input['first_contact_with'] ??= '';
        $input['docs_where'] ??= '';
        $input['docs_ready'] ??= 0;
        $input['signed'] ??= 0;
        $input['registered'] ??= 0;
        $input['text'] ??= '';
        $input['notes'] ??= '';
        $input['processed'] ??= 0;
        $input['needs_dimissorial'] ??= 0;
        $input['dimissorial_issuer'] ??= '';
        $input['birth_place'] ??= '';
        $input['first_contact_on'] = $this->formatDateForValidation($input['first_contact_on'] ?? null);
        $input['appointment'] = $this->formatDateTimeForValidation($input['appointment'] ?? null);
        $input['dimissorial_requested'] = $this->formatDateForValidation($input['dimissorial_requested'] ?? null);
        $input['dimissorial_received'] = $this->formatDateForValidation($input['dimissorial_received'] ?? null);
        $input['dob'] = $this->formatDateForValidation($input['dob'] ?? null);

        return $input;
    }

    /**
     * @param  mixed  $value
     * @return mixed
     */
    protected function formatDateForValidation($value)
    {
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->setTimezone('Europe/Berlin')->format('d.m.Y');
        }

        return $value;
    }

    /**
     * @param  mixed  $value
     * @return mixed
     */
    protected function formatDateTimeForValidation($value)
    {
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->setTimezone('Europe/Berlin')->format('d.m.Y H:i');
        }

        return $value;
    }

    /**
     * @throws ValidationException
     */
    protected function authorizeCityWriteAccess(User $user, int|string|null $cityId): void
    {
        if (! empty($cityId) && ! $user->isAdmin) {
            $allowed = $user->writableCities->pluck('id')->contains((int) $cityId);
            if (! $allowed) {
                throw ValidationException::withMessages(['city_id' => 'Für diese Kirchengemeinde fehlen Schreibrechte.']);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function normalizeValidatedInput(array $input): array
    {
        $input['dob'] = $this->parseDate($input['dob'] ?? null);
        $input['first_contact_on'] = $this->parseDate($input['first_contact_on'] ?? null);
        $input['dimissorial_requested'] = $this->parseDate($input['dimissorial_requested'] ?? null);
        $input['dimissorial_received'] = $this->parseDate($input['dimissorial_received'] ?? null);
        $input['appointment'] = $this->parseDateTime($input['appointment'] ?? null);

        return $input;
    }

    /**
     * @param  mixed  $value
     */
    protected function parseDate($value): ?Carbon
    {
        if (empty($value)) {
            return null;
        }
        if ($value instanceof Carbon) {
            return $value;
        }

        /** @var string|int|float|DateTimeInterface $value */
        if (is_scalar($value) && preg_match('/^\d{2}\.\d{2}\.\d{4}$/', (string) $value) === 1) {
            return Carbon::createFromFormat('d.m.Y', (string) $value);
        }

        return Carbon::parse($value);
    }

    /**
     * @param  mixed  $value
     */
    protected function parseDateTime($value): ?Carbon
    {
        if (empty($value)) {
            return null;
        }
        if ($value instanceof Carbon) {
            return $value;
        }

        /** @var string|int|float|DateTimeInterface $value */
        if (is_scalar($value) && preg_match('/^\d{2}\.\d{2}\.\d{4} \d{2}:\d{2}$/', (string) $value) === 1) {
            $parsed = Carbon::createFromFormat('d.m.Y H:i', (string) $value, 'Europe/Berlin');

            return ($parsed ?: Carbon::parse($value, 'Europe/Berlin'))->setTimezone('UTC');
        }

        return Carbon::parse($value, 'Europe/Berlin')->setTimezone('UTC');
    }

    /**
     * @return array<string, mixed>
     */
    protected function draftDefaults(User $user, ?Service $service): array
    {
        $draftCityId = $service?->city_id ?: $user->writableCities->first()?->id ?: City::query()->value('id');

        return [
            'candidate_name' => '',
            'candidate_address' => '',
            'candidate_zip' => '',
            'candidate_city' => '',
            'candidate_email' => '',
            'candidate_phone' => '',
            'first_contact_with' => '',
            'appointment' => now(),
            'registered' => 0,
            'signed' => 0,
            'docs_ready' => 0,
            'docs_where' => '',
            'service_id' => $service?->id,
            'city_id' => $draftCityId,
            'text' => '',
            'notes' => '',
            'processed' => 0,
        ];
    }
}
