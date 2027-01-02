<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <christoph@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace App\Services;

use App\Models\Calendar\External\CalendarConnection;
use App\Models\Comment;
use App\Models\Leave\Absence;
use App\Models\Leave\Replacement;
use App\Models\Parish;
use App\Models\People\Participant;
use App\Models\People\Team;
use App\Models\People\User;
use App\Models\Subscription;
use App\Models\UserSetting;
use Illuminate\Database\Eloquent\Builder;

/**
 * Führt Benutzerkonten zusammen und überträgt Rollen, Gemeindeberechtigungen
 * sowie fachliche Zuordnungen in den übrigen Domänen.
 */
class UserMergeService
{
    /**
     * Erzeugt den Dienst mit zentralem Credential-Widerruf.
     */
    public function __construct(private readonly UserCredentialRevocationService $credentials) {}

    /**
     * Führt das Quellkonto in das Zielkonto zusammen.
     */
    public function merge(User $source, User $target): void
    {
        $this->credentials->revokeAllForUser($source, true, true);
        $this->credentials->revokeAllForUser($target, true, true);
        if ((! $target->isOfficialUser) && $source->isOfficialUser) {
            $target->roles()->sync($source->roles->pluck('id'));
            $target->permissions()->sync($source->permissions->pluck('id'));
            $target->update([
                'manage_absences' => $source->manage_absences,
                'preference_cities' => $source->preference_cities,
            ]);
        }

        $permissionRank = ['n' => 0, 'r' => 1, 'w' => 2, 'a' => 3];
        foreach ($source->cities as $city) {
            $sourcePermission = $city->pivot->permission;
            $targetCity = $target->cities()->where('cities.id', $city->id)->first();
            if ($targetCity === null) {
                $target->cities()->attach($city->id, ['permission' => $sourcePermission]);
            } elseif (is_string($sourcePermission)
                && ($permissionRank[$sourcePermission] ?? 0) > ($permissionRank[$targetCity->pivot->permission] ?? 0)) {
                $target->cities()->updateExistingPivot($city->id, ['permission' => $sourcePermission]);
            }
        }

        $target->cityScopes()->syncWithoutDetaching($source->cityScopes->pluck('id')->toArray());
        $target->homeCities()->syncWithoutDetaching($source->homeCities->pluck('id')->toArray());
        $target->pools()->syncWithoutDetaching($source->pools->pluck('id')->toArray());

        Absence::where('user_id', $source->id)->update(['user_id' => $target->id]);
        CalendarConnection::where('user_id', $source->id)->update(['user_id' => $target->id]);
        Comment::where('user_id', $source->id)->update(['user_id' => $target->id]);
        Participant::where('user_id', $source->id)->update(['user_id' => $target->id]);
        Subscription::where('user_id', $source->id)->update(['user_id' => $target->id]);
        UserSetting::where('user_id', $source->id)->update(['user_id' => $target->id]);

        foreach ($source->parishes as $parish) {
            /** @var Parish $parish */
            $parish->users()->detach($source->id);
            $parish->users()->syncWithoutDetaching([$target->id]);
        }

        foreach ($source->teams as $team) {
            /** @var Team $team */
            $team->users()->detach($source->id);
            $team->users()->syncWithoutDetaching([$target->id]);
        }

        Replacement::whereHas('users', function (Builder $query) use ($source): void {
            $query->where('user_id', $source->id);
        })->get()->each(function (Replacement $replacement) use ($target, $source): void {
            $replacement->users()->detach($source->id);
            $replacement->users()->syncWithoutDetaching([$target->id]);
        });
    }
}
