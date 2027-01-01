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

use App\Models\DomainHistoryEntry;
use App\Models\Leave\Absence;
use App\Models\OfferingSettlement;
use App\Models\People\User;
use App\Models\Service;
use App\Services\RoleService;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Regelt den lesenden Zugriff auf fachliche Historieneinträge.
 */
class DomainHistoryPolicy
{
    use HandlesAuthorization;

    /**
     * Verweigert eine globale Historienauflistung ohne Fachobjektbezug.
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Prüft den Zugriff anhand des historisierten Fachobjekts oder der eigenen Entscheidung.
     */
    public function view(User $user, DomainHistoryEntry $entry): bool
    {
        if ($user->hasRole(RoleService::ROLE_SUPER_ADMIN)) {
            return true;
        }
        $subjectId = trim($entry->subject_id);
        if ($subjectId === '') {
            return false;
        }

        return match ($entry->subject_type) {
            'absence' => $this->canViewAbsence($user, $subjectId),
            'offering_settlement' => $this->canViewOfferingSettlement($user, $subjectId),
            'service' => $this->canViewService($user, $subjectId),
            default => $this->sameId($entry->actor_id, $user->getKey()),
        };
    }

    /**
     * Vergleicht zwei Kennungen typsicher als Text.
     */
    private function sameId(mixed $left, mixed $right): bool
    {
        if (! is_int($left) && ! is_string($left)) {
            return false;
        }
        if (! is_int($right) && ! is_string($right)) {
            return false;
        }

        return (string) $left === (string) $right;
    }

    /**
     * Prüft den Zugriff auf die Historie einer Abwesenheit über die Abwesenheits-Policy.
     */
    private function canViewAbsence(User $user, string $subjectId): bool
    {
        if (! ctype_digit($subjectId)) {
            return false;
        }
        $absence = Absence::withTrashed()->find((int) $subjectId);

        return $absence !== null && $user->can('view', $absence);
    }

    /**
     * Prüft den Zugriff auf die Historie einer Opferabrechnung über deren Policy.
     */
    private function canViewOfferingSettlement(User $user, string $subjectId): bool
    {
        if (! ctype_digit($subjectId)) {
            return false;
        }
        $settlement = OfferingSettlement::query()->with('service')->find((int) $subjectId);

        return $settlement !== null && $user->can('view', $settlement);
    }

    /**
     * Prüft den Zugriff auf die Historie eines Gottesdiensts über dessen Gemeinde.
     */
    private function canViewService(User $user, string $subjectId): bool
    {
        if (! ctype_digit($subjectId)) {
            return false;
        }
        $service = Service::withTrashed()->find((int) $subjectId);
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
