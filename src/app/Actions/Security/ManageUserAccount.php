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

namespace App\Actions\Security;

use App\Models\People\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Passkey;

/** Apply Super-Admin-only account security changes to another user. */
class ManageUserAccount
{
    /** Persist whether the target account is blocked from web sign-in. */
    public function setLocked(User $actor, User $target, bool $locked): void
    {
        Gate::forUser($actor)->authorize('manageAccount', $target);

        DB::transaction(function () use ($target, $locked): void {
            $lockedTarget = $this->findLockedTarget($target->getKey());
            $lockedTarget->forceFill(['is_locked' => $locked])->save();
            if ($locked) {
                $lockedTarget->revokeAccountCredentials(true, true);
            }
        });
    }

    /** Revoke every discoverable passkey associated with the target account. */
    public function revokePasskeys(User $actor, User $target): void
    {
        Gate::forUser($actor)->authorize('manageAccount', $target);

        DB::transaction(function () use ($target): void {
            $lockedTarget = $this->findLockedTarget($target->getKey());
            $lockedTarget->passkeys()->delete();
        });
    }

    /** Rename one passkey belonging to a managed account. */
    public function renamePasskey(User $actor, User $target, Passkey $passkey, string $name): void
    {
        Gate::forUser($actor)->authorize('manageAccount', $target);

        $this->transaction(function () use ($target, $passkey, $name): void {
            $lockedTarget = $this->findLockedTarget($target->getKey());
            /** @var Passkey $lockedPasskey */
            $lockedPasskey = $lockedTarget->passkeys()->lockForUpdate()->findOrFail($passkey->getKey());
            $duplicate = $lockedTarget->passkeys()
                ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])
                ->whereKeyNot($lockedPasskey->getKey())
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'name' => 'Dieser Gerätename wird bereits für einen Passkey verwendet. Bitte wähle einen anderen Namen.',
                ]);
            }

            $lockedPasskey->update(['name' => $name]);
        });
    }

    /** Revoke one passkey belonging to a managed account. */
    public function revokePasskey(User $actor, User $target, Passkey $passkey): void
    {
        Gate::forUser($actor)->authorize('manageAccount', $target);

        $this->transaction(function () use ($target, $passkey): void {
            $lockedTarget = $this->findLockedTarget($target->getKey());
            /** @var Passkey $lockedPasskey */
            $lockedPasskey = $lockedTarget->passkeys()->lockForUpdate()->findOrFail($passkey->getKey());
            $lockedPasskey->delete();
        });
    }

    /** Run a transaction callback immediately so checked failures roll it back.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback  Operation to run inside the transaction.
     * @return TResult Result returned by the callback.
     *
     * @param-immediately-invoked-callable $callback
     */
    private function transaction(Closure $callback): mixed
    {
        return DB::transaction($callback);
    }

    /** Remove sign-in credentials while retaining the person's record and relationships. */
    public function resetToPerson(User $actor, User $target): void
    {
        Gate::forUser($actor)->authorize('manageAccount', $target);

        DB::transaction(function () use ($target): void {
            $lockedTarget = $this->findLockedTarget($target->getKey());
            $userId = $lockedTarget->getKey();
            $lockedTarget->disableTwoFactor();
            $lockedTarget->passkeys()->delete();
            $lockedTarget->revokeAccountCredentials(true, false);
            $lockedTarget->forceFill([
                'is_official_user' => false,
                'is_locked' => false,
                'password' => null,
                'must_change_password' => false,
                'api_token' => null,
                'remember_token' => Str::random(60),
                'two_factor_recovery_required_at' => null,
                'two_factor_recovery_attempts' => 0,
                'two_factor_recovery_attempted_at' => null,
            ])->save();

            DB::table('passwordless_login_links')
                ->where('user_id', $userId)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now(), 'updated_at' => now()]);
            DB::table('two_factor_login_challenges')
                ->where('user_id', $userId)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now(), 'updated_at' => now()]);

            if (config('session.driver') === 'database') {
                /** @var string|null $sessionConnection */
                $sessionConnection = config('session.connection') ?: config('database.default');
                /** @var string $sessionTable */
                $sessionTable = config('session.table', 'sessions');
                DB::connection($sessionConnection)
                    ->table($sessionTable)
                    ->where('user_id', $userId)
                    ->delete();
            }
        });
    }

    /**
     * Load the target account with a row lock so concurrent changes cannot be lost.
     *
     * The lookup intentionally lives outside transaction closures: the checked
     * ModelNotFoundException of findOrFail() cannot be declared on a callable.
     *
     * @param  mixed  $userId  Primary key of the account to lock.
     * @return User The locked account instance.
     */
    private function findLockedTarget(mixed $userId): User
    {
        /** @var User $lockedTarget */
        $lockedTarget = User::query()->lockForUpdate()->findOrFail($userId);

        return $lockedTarget;
    }
}
