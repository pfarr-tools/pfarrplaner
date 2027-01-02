<?php

namespace App\Actions\Security;

use App\Models\People\TwoFactorRecoveryAudit;
use App\Models\People\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RoundlyConsulting\TwoFactor\Contracts\ReplayGuard;
use RoundlyConsulting\TwoFactor\Contracts\TwoFactorService;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/** Revoke a target account's lost factor and record the recovery atomically. */
class RecoverUserTwoFactor
{
    /**
     * Run a recovery callback inside a single database transaction.
     *
     * The callback is invoked immediately, so checked exceptions thrown by the
     * recovery steps propagate to the caller and roll the transaction back.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback  Recovery steps to execute.
     *
     * @param-immediately-invoked-callable $callback
     *
     * @param  int<1, max>  $attempts  Maximum number of deadlock retries.
     * @return TResult Value returned by the callback.
     */
    private function transaction(Closure $callback, int $attempts): mixed
    {
        return DB::transaction($callback, $attempts);
    }

    /** Revoke target factors, sessions and tokens after fresh actor authentication. */
    public function execute(
        User $actor,
        User $target,
        string $code,
        string $supportReference,
        string $ipAddress,
    ): TwoFactorRecoveryAudit {
        if ($actor->getKey() === $target->getKey()) {
            throw new AuthorizationException('Ein Super-Admin kann die eigene Zwei-Faktor-Authentifizierung nicht wiederherstellen.');
        }

        Gate::forUser($actor)->authorize('recoverTwoFactor', $target);

        if (config('session.driver') !== 'database') {
            throw new ServiceUnavailableHttpException(
                null,
                'Die Wiederherstellung ist nur mit dem Datenbank-Sessiontreiber verfügbar.',
            );
        }

        $sessionConnection = config('session.connection');
        if (! empty($sessionConnection) && $sessionConnection !== config('database.default')) {
            throw new ServiceUnavailableHttpException(
                null,
                'Die Session- und Anwendungsdatenbank müssen für eine atomare Wiederherstellung dieselbe Verbindung verwenden.',
            );
        }

        $failure = null;
        $audit = $this->transaction(function () use (
            &$failure,
            $actor,
            $target,
            $code,
            $supportReference,
            $ipAddress,
        ): ?TwoFactorRecoveryAudit {
            $failure = null;
            /** @var User $lockedActor */
            $lockedActor = User::query()->lockForUpdate()->findOrFail($actor->getKey());
            $attemptedAt = $lockedActor->two_factor_recovery_attempted_at;
            $attempts = $attemptedAt !== null && Carbon::parse($attemptedAt)->greaterThan(now()->subMinute())
                ? (int) $lockedActor->two_factor_recovery_attempts
                : 0;

            if ($attempts >= 5) {
                $failure = 'rate_limit';

                return null;
            }

            if (! $lockedActor->hasTwoFactorEnabled()) {
                throw ValidationException::withMessages([
                    'code' => 'Für diese Wiederherstellung ist ein bestätigter TOTP-Faktor erforderlich.',
                ]);
            }

            $secret = $lockedActor->twoFactorSecret();
            $timestep = $secret === null ? false : app(TwoFactorService::class)->verify($secret, $code);
            $codeVerified = $timestep !== false
                && app(ReplayGuard::class)->claim($lockedActor, $timestep);

            if (! $codeVerified) {
                $lockedActor->forceFill([
                    'two_factor_recovery_attempts' => $attempts + 1,
                    'two_factor_recovery_attempted_at' => now(),
                ])->save();
                $failure = 'code';

                return null;
            }

            /** @var User $lockedTarget */
            $lockedTarget = User::query()->lockForUpdate()->findOrFail($target->getKey());

            if (! $lockedTarget->hasTwoFactorEnabled() && ! $lockedTarget->hasPendingTwoFactor()) {
                throw ValidationException::withMessages([
                    'recovery' => 'Für dieses Konto ist kein wiederherstellbarer Zwei-Faktor-Status vorhanden.',
                ]);
            }

            $lockedActor->forceFill([
                'two_factor_recovery_attempts' => 0,
                'two_factor_recovery_attempted_at' => null,
            ])->save();

            $lockedTarget->disableTwoFactor();
            $lockedTarget->revokeAccountCredentials(true, false);
            $lockedTarget->forceFill([
                'two_factor_recovery_required_at' => now(),
                'api_token' => hash('sha256', Str::random(60)),
                'remember_token' => Str::random(60),
            ])->save();

            DB::table('two_factor_login_challenges')
                ->where('user_id', $lockedTarget->getKey())
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now(), 'updated_at' => now()]);

            DB::table('passwordless_login_links')
                ->where('user_id', $lockedTarget->getKey())
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now(), 'updated_at' => now()]);

            /** @var string|null $databaseConnection */
            $databaseConnection = config('database.default');
            /** @var string $sessionTable */
            $sessionTable = config('session.table', 'sessions');
            DB::connection($databaseConnection)
                ->table($sessionTable)
                ->where('user_id', $lockedTarget->getKey())
                ->delete();

            return TwoFactorRecoveryAudit::query()->create([
                'actor_user_id' => $lockedActor->getKey(),
                'target_user_id' => $lockedTarget->getKey(),
                'support_reference' => $supportReference,
                'ip_address' => $ipAddress,
            ]);
        }, 3);

        if ($failure === 'rate_limit') {
            throw new TooManyRequestsHttpException(null, 'Zu viele Versuche. Bitte später erneut versuchen.');
        }

        if ($failure === 'code') {
            throw ValidationException::withMessages([
                'code' => 'Der Sicherheitscode ist ungültig oder nicht mehr verfügbar.',
            ]);
        }

        if (! $audit instanceof TwoFactorRecoveryAudit) {
            throw new \LogicException('Die Wiederherstellung wurde ohne Ergebnis beendet.');
        }

        return $audit;
    }
}
