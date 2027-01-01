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

namespace App\Actions\Wedding;

use App\Architecture\ModuleRegistry;
use App\Models\People\User;
use App\Models\Rites\Wedding;
use App\Models\Service;
use App\Traits\ParsesGermanDatesTrait;
use Illuminate\Validation\ValidationException;

/**
 * Bereitet Trauungsdaten für die Validierung und Speicherung vor.
 *
 * Das Trait ergänzt fehlende Text- und Kontrollfelder, prüft die Schreibrechte
 * für den zugehörigen Gottesdienst und wandelt deutsche Datums- und
 * Uhrzeitangaben in die Datenbankdarstellung um.
 */
trait NormalizesWeddingData
{
    use ParsesGermanDatesTrait;

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function prepareInputForValidation(array $input): array
    {
        if (isset($input['service']) && ! isset($input['service_id'])) {
            $input['service_id'] = $input['service'];
        }

        $input['text'] ??= '';
        $input['docs_where'] ??= '';
        $input['registration_document'] ??= '';
        $input['registered'] ??= 0;
        $input['signed'] ??= 0;
        $input['docs_ready'] ??= 0;
        $input['notes'] ??= '';
        $input['music'] ??= '';
        $input['gift'] ??= '';
        $input['flowers'] ??= '';
        $input['docs_format'] ??= 0;
        $input['needs_permission'] ??= 0;
        $input['processed'] ??= 0;

        return $input;
    }

    /**
     * @throws ValidationException
     */
    protected function authorizeServiceWriteAccess(User $user, int|string|null $serviceId): void
    {
        if (! empty($serviceId) && ! $user->isAdmin) {
            $service = Service::find($serviceId);
            $allowed = $service !== null && $user->writableCities->pluck('id')->contains((int) $service->city_id);
            if (! $allowed) {
                throw ValidationException::withMessages(['service_id' => 'Für diesen Gottesdienst fehlen Schreibrechte.']);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function normalizeValidatedInput(array $input): array
    {
        $input['appointment'] = $this->parseDateTime($input['appointment'] ?? null);
        $input['spouse1_dob'] = $this->parseDate($input['spouse1_dob'] ?? null);
        $input['spouse1_dimissorial_requested'] = $this->parseDate($input['spouse1_dimissorial_requested'] ?? null);
        $input['spouse1_dimissorial_received'] = $this->parseDate($input['spouse1_dimissorial_received'] ?? null);
        $input['spouse2_dob'] = $this->parseDate($input['spouse2_dob'] ?? null);
        $input['spouse2_dimissorial_requested'] = $this->parseDate($input['spouse2_dimissorial_requested'] ?? null);
        $input['spouse2_dimissorial_received'] = $this->parseDate($input['spouse2_dimissorial_received'] ?? null);
        $input['permission_requested'] = $this->parseDate($input['permission_requested'] ?? null);
        $input['permission_received'] = $this->parseDate($input['permission_received'] ?? null);

        return $input;
    }

    /**
     * @return array<string, mixed>
     */
    protected function draftDefaults(Service $service): array
    {
        return array_merge(app(ModuleRegistry::class)->emptyDefaultsFor(Wedding::class), [
            'service_id' => $service->id,
        ]);
    }
}
