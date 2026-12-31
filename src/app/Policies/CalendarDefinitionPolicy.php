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
    public function create(User $user): bool
    {
        return true;
    }

    public function view(User $user, CalendarDefinition $definition): bool
    {
        return $this->owns($user, $definition);
    }

    public function update(User $user, CalendarDefinition $definition): bool
    {
        return $this->owns($user, $definition);
    }

    public function delete(User $user, CalendarDefinition $definition): bool
    {
        return $this->owns($user, $definition);
    }

    private function owns(User $user, CalendarDefinition $definition): bool
    {
        $ownerId = $definition->getAttribute('owner_id');
        $userId = $user->getKey();

        return is_numeric($ownerId) && is_numeric($userId) && (int) $ownerId === (int) $userId;
    }
}
