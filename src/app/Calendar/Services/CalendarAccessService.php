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

namespace App\Calendar\Services;

use App\Calendar\Contracts\CalendarAccessEvaluator;
use App\Calendar\Data\CalendarAccessContext;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Models\Calendar\CalendarEntry;
use App\Models\People\User;

/**
 * Bestimmt Sichtbarkeitskontext und prüft Objektzugriffe auf Kalendereinträge.
 */
class CalendarAccessService implements CalendarAccessEvaluator
{
    /**
     * Erzeugt den Zugriffskontext für einen Benutzer oder einen Gast.
     *
     * @param  list<int|string>  $viewableAbsenceUserIds  Explizit für Abwesenheitsleser freigegebene Konten.
     */
    public function forUser(?User $user, array $viewableAbsenceUserIds = []): CalendarAccessContext
    {
        if (! $user instanceof User) {
            return CalendarAccessContext::guest();
        }
        $userId = $user->id;
        $isAdmin = (bool) $user->isAdmin;
        $cityIds = [];
        foreach ($user->cities()->get() as $city) {
            $cityId = $city->id;
            if (is_int($cityId) || is_string($cityId)) {
                $cityIds[] = $cityId;
            }
        }
        $roles = [];
        foreach ($user->roles()->get() as $role) {
            $roleName = $role->getAttribute('name');
            if (is_string($roleName)) {
                $roles[] = $roleName;
            }
        }

        return new CalendarAccessContext(
            authenticated: true,
            isAdmin: $isAdmin,
            userId: is_int($userId) || is_string($userId) ? (int) $userId : null,
            cityIds: array_values(array_unique($cityIds)),
            roles: $roles,
            viewableAbsenceUserIds: array_values(array_unique($viewableAbsenceUserIds)),
        );
    }

    /**
     * Prüft, ob ein Eintrag im gegebenen Kontext sichtbar ist.
     *
     * Öffentliche Einträge sind für alle sichtbar; interne nur für angemeldete
     * Benutzer mit Zugriff auf mindestens eine zugeordnete Gemeinde (oder ohne
     * Gemeindebezug); private und vertrauliche ausschließlich für
     * Administrator:innen oder direkt Beteiligte.
     */
    public function canView(CalendarEntry $entry, CalendarAccessContext $context): bool
    {
        if ($context->isAdmin) {
            return true;
        }
        $visibility = $entry->visibility;
        if ($visibility === CalendarEntryVisibility::PUBLIC) {
            return true;
        }
        if ($entry->source_type === 'absence'
            && $context->authenticated
            && $this->canViewAbsenceOwner($entry, $context)) {
            return true;
        }
        if ($visibility === CalendarEntryVisibility::INTERNAL) {
            if (! $context->authenticated) {
                return false;
            }
            $cityIds = [];
            foreach ($entry->cities as $city) {
                if (is_int($city->id) || is_string($city->id)) {
                    $cityIds[] = $city->id;
                }
            }
            if ($cityIds === []) {
                return true;
            }

            return array_intersect($cityIds, $context->cityIds) !== [];
        }
        if ($context->userId === null) {
            return false;
        }
        if ($entry->relationLoaded('users')) {
            $users = $entry->getRelation('users');
            if (is_iterable($users)) {
                foreach ($users as $user) {
                    $userId = $user instanceof User ? $user->getKey() : null;
                    if ((is_int($userId) || is_string($userId))
                        && (string) $userId === (string) $context->userId) {
                        return true;
                    }
                }
            }

            return false;
        }

        return $entry->users()->whereKey($context->userId)->exists();
    }

    /**
     * Prüft, ob das Eigentümerkonto einer Abwesenheit im Kontext freigegeben ist.
     */
    private function canViewAbsenceOwner(CalendarEntry $entry, CalendarAccessContext $context): bool
    {
        $metadata = $entry->metadata;
        $ownerId = is_array($metadata) ? ($metadata['user_id'] ?? null) : null;
        if (! is_int($ownerId) && ! is_string($ownerId)) {
            return false;
        }
        $candidate = (string) $ownerId;
        foreach ($context->viewableAbsenceUserIds as $allowedId) {
            if ((string) $allowedId === $candidate) {
                return true;
            }
        }

        return false;
    }
}
