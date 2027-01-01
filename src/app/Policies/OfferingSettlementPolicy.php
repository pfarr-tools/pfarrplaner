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

namespace App\Policies;

use App\Models\OfferingSettlement;
use App\Models\People\User;
use App\Models\Service;
use App\Services\RoleService;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Regelt Lesen und Korrigieren abgeschlossener Opferabrechnungen.
 */
class OfferingSettlementPolicy
{
    use HandlesAuthorization;

    /**
     * Prüft, ob die Person die Opferurkunde einsehen und herunterladen darf.
     */
    public function view(User $user, OfferingSettlement $settlement): bool
    {
        return $this->canAccessService($user, $settlement);
    }

    /**
     * Prüft, ob die Person eine Korrektur der abgeschlossenen Abrechnung anstoßen darf.
     */
    public function correct(User $user, OfferingSettlement $settlement): bool
    {
        if ($user->hasRole(RoleService::ROLE_SUPER_ADMIN)) {
            return true;
        }
        $service = $settlement->service;
        if (! $service instanceof Service) {
            return false;
        }

        return $user->can('update', $service);
    }

    /**
     * Prüft die Grundvoraussetzungen für eine Statusänderung durch einen Akteur.
     */
    public function transition(User $user, OfferingSettlement $settlement): bool
    {
        return $this->correct($user, $settlement);
    }

    /**
     * Prüft die Gemeindeberechtigung für Ansicht und Download.
     */
    private function canAccessService(User $user, OfferingSettlement $settlement): bool
    {
        if ($user->hasRole(RoleService::ROLE_SUPER_ADMIN)) {
            return true;
        }
        $service = $settlement->service;
        if (! $service instanceof Service) {
            return false;
        }
        if ($user->isAdmin) {
            return true;
        }
        $cityId = $service->city_id;

        return (is_int($cityId) || is_string($cityId))
            && $user->cities()->where('cities.id', $cityId)->exists();
    }
}
