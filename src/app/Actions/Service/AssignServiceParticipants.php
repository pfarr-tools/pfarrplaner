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

namespace App\Actions\Service;

use App\Actions\Concerns\RunsInTransaction;
use App\Events\ServiceRealtimeChanged;
use App\Models\People\User;
use App\Models\Service;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Weist Gottesdienst-Mitwirkende über einen HTTP-unabhängigen Pfad zu.
 */
class AssignServiceParticipants
{
    use RunsInTransaction;

    /**
     * Synchronisiert Dienste und Personen transaktional mit Zeilensperre.
     *
     * @param  list<int|string>  $ministries  Dienste/Kategorien.
     * @param  list<int|string>  $users  Personen-IDs.
     *
     * @throws AuthorizationException Wenn der Akteur den Gottesdienst nicht ändern darf.
     */
    public function assign(
        User $actor,
        Service $service,
        array $ministries,
        array $users,
        bool $exclusive = false,
        bool $noToggle = false,
    ): Service {
        Gate::forUser($actor)->authorize('update', $service);

        $updated = $this->transaction(function () use ($service, $ministries, $users, $exclusive, $noToggle): Service {
            $locked = Service::query()->lockForUpdate()->findOrFail($service->id);
            $participants = $locked->getSyncableParticipantsArray();
            foreach ($ministries as $ministry) {
                if (! is_scalar($ministry)) {
                    continue;
                }
                $ministry = (string) $ministry;
                if (! isset($participants[$ministry])) {
                    $participants[$ministry] = [];
                }
                $existing = $participants[$ministry];
                if ($exclusive) {
                    $participants[$ministry] = [];
                }
                foreach ($users as $userId) {
                    if (! is_int($userId) && ! is_string($userId)) {
                        continue;
                    }
                    if (! $noToggle) {
                        if (isset($existing[$userId])) {
                            unset($participants[$ministry][$userId]);
                        } else {
                            $participants[$ministry][$userId]['category'] = $ministry;
                        }
                    } else {
                        $participants[$ministry][$userId]['category'] = $ministry;
                    }
                }
            }
            $locked->syncParticipantsFromArray($participants);

            return $locked;
        });
        ServiceRealtimeChanged::dispatch('updated', $updated);

        return $updated->refresh();
    }
}
