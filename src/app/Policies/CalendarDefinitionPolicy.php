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

use App\Models\Calendar\CalendarDefinition;
use App\Models\People\User;

/**
 * Autorisiert die Verwaltung eigener Kalenderdefinitionen.
 */
class CalendarDefinitionPolicy
{
    /**
     * Erlaubt das Anlegen eigener Kalenderdefinitionen.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Erlaubt das Lesen eigener Kalenderdefinitionen.
     */
    public function view(User $user, CalendarDefinition $definition): bool
    {
        return $this->owns($user, $definition);
    }

    /**
     * Erlaubt das Ändern eigener Kalenderdefinitionen.
     */
    public function update(User $user, CalendarDefinition $definition): bool
    {
        return $this->owns($user, $definition);
    }

    /**
     * Erlaubt das Löschen eigener Kalenderdefinitionen.
     */
    public function delete(User $user, CalendarDefinition $definition): bool
    {
        return $this->owns($user, $definition);
    }

    /**
     * Prüft, ob der Benutzer Eigentümer der Definition ist.
     */
    private function owns(User $user, CalendarDefinition $definition): bool
    {
        $ownerId = $definition->getAttribute('owner_id');
        $userId = $user->getKey();

        return is_numeric($ownerId) && is_numeric($userId) && (int) $ownerId === (int) $userId;
    }
}
