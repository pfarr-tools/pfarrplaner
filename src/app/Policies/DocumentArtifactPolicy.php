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

use App\Models\DocumentArtifact;
use App\Models\OfferingSettlement;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Regelt den Zugriff auf unveränderliche Dokumentartefakte anhand von Eigentümer und Gemeinde.
 *
 * Lokale Administratorrechte allein öffnen keine fremden Artefakte; entscheidend sind
 * Erstellerbezug, Gemeindezuordnung oder übergeordnete Rolle.
 */
class DocumentArtifactPolicy
{
    use HandlesAuthorization;

    /**
     * Verweigert eine globale Auflistung, weil Artefakte nur über ihren Kontext erreichbar sind.
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Prüft den lesenden Zugriff auf ein Dokumentartefakt.
     */
    public function view(User $user, DocumentArtifact $artifact): bool
    {
        if ($user->isSuperAdmin) {
            return true;
        }
        $userId = $this->stringId($user->getKey());
        $createdBy = $this->stringId($artifact->getAttribute('created_by'));
        if ($userId === null) {
            return false;
        }
        if ($createdBy !== null && $createdBy === $userId) {
            return true;
        }
        $ownerType = $artifact->owner_type;
        $ownerId = $artifact->owner_id;
        if ($ownerType === null || $ownerId === null || $ownerId === '') {
            return false;
        }

        return match ($ownerType) {
            'service' => $this->canAccessService($user, $ownerId),
            'offering_settlement' => $this->canAccessOfferingSettlement($user, $ownerId),
            'city' => $this->canAccessCity($user, $ownerId),
            'user' => $ownerId === $userId,
            default => false,
        };
    }

    /**
     * Normalisiert eine Kennung auf einen nichtleeren Textwert.
     */
    private function stringId(mixed $value): ?string
    {
        if (is_int($value) || (is_string($value) && $value !== '')) {
            return (string) $value;
        }

        return null;
    }

    /**
     * Prüft den Zugriff auf ein Dienst-Artefakt über die Gemeinde des Gottesdiensts.
     */
    private function canAccessService(User $user, string $serviceId): bool
    {
        if (! ctype_digit($serviceId)) {
            return false;
        }
        $service = Service::withTrashed()->find((int) $serviceId);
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

    /**
     * Prüft den Zugriff auf ein Artefakt einer Opferabrechnung über deren Gottesdienst.
     */
    private function canAccessOfferingSettlement(User $user, string $settlementId): bool
    {
        if (! ctype_digit($settlementId)) {
            return false;
        }
        $settlement = OfferingSettlement::query()->with('service')->find((int) $settlementId);
        if (! $settlement instanceof OfferingSettlement) {
            return false;
        }
        if ($user->isAdmin) {
            return true;
        }
        $service = $settlement->service;
        if (! $service instanceof Service) {
            return false;
        }
        $cityId = $service->city_id;

        return (is_int($cityId) || is_string($cityId))
            && $user->cities()->where('cities.id', $cityId)->exists();
    }

    /**
     * Prüft den Zugriff auf ein Gemeinde-Artefakt.
     */
    private function canAccessCity(User $user, string $cityId): bool
    {
        if (! ctype_digit($cityId)) {
            return false;
        }
        $city = City::query()->find((int) $cityId);
        if (! $city instanceof City) {
            return false;
        }
        if ($user->isAdmin) {
            return true;
        }

        return $user->cities()->where('cities.id', $city->getKey())->exists();
    }
}
