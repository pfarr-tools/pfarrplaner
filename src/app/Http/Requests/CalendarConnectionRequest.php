<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

namespace App\Http\Requests;

use App\Models\Calendar\External\CalendarConnection;
use App\Models\People\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/** Authorizes and validates a user's calendar connection changes. */
class CalendarConnectionRequest extends FormRequest
{
    /** Ensure only the owner may update a connection and users may create their own. */
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user instanceof User) {
            return false;
        }

        $calendarConnection = $this->route('calendarConnection');

        return $calendarConnection instanceof CalendarConnection
            ? Gate::forUser($user)->allows('update', $calendarConnection)
            : Gate::forUser($user)->allows('create', CalendarConnection::class);
    }

    /**
     * Return the rules that validate the profile's calendar connection form.
     *
     * @return array<string, list<string>> Validation rules by input path.
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'include_vacations' => ['nullable', 'integer', 'in:0,1'],
            'include_hidden' => ['sometimes', 'boolean'],
            'include_alternate' => ['sometimes', 'boolean'],
            'include_rite_anniversaries' => ['sometimes', 'boolean'],
            'cities' => ['nullable', 'array'],
            'cities.*' => ['required', 'array'],
            'cities.*.connection_type' => ['required', 'integer', 'in:0,1,2'],
        ];
    }

    /**
     * Reject city identifiers outside the current user's directly assigned cities.
     *
     * @param  Validator  $validator  Validator receiving custom authorization errors.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $user = $this->user();
            $cities = $this->input('cities', []);
            if (! $user instanceof User || ! is_array($cities)) {
                return;
            }

            $allowedCityIds = $user->cities()
                ->pluck('cities.id')
                ->map(static fn (mixed $cityId): string => is_int($cityId) || is_string($cityId)
                    ? (string) $cityId
                    : '')
                ->all();

            foreach (array_keys($cities) as $cityId) {
                $cityKey = (string) $cityId;
                if (! ctype_digit($cityKey) || ! in_array($cityKey, $allowedCityIds, true)) {
                    $validator->errors()->add(
                        "cities.{$cityId}",
                        'Für diese Gemeinde besteht keine Berechtigung.'
                    );
                }
            }
        });
    }
}
