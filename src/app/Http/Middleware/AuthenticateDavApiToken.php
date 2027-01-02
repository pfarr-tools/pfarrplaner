<?php

namespace App\Http\Middleware;

use App\Http\Middleware\Support\LegacyApiTokenRotation;
use App\Models\People\User;
use App\Services\ApiTokenAuthenticator;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/** Authenticate CalDAV Basic credentials with a dedicated API token, never an account password. */
class AuthenticateDavApiToken
{
    /** Require valid API-token credentials for a calendar-enabled official account. */
    public function handle(Request $request, Closure $next): Response
    {
        $email = $request->getUser();
        $token = $request->getPassword();
        $rateKey = 'caldav-auth:'.sha1((is_string($email) ? strtolower($email) : '').'|'.($request->ip() ?? 'unknown'));
        $maxAttempts = config('caldav.auth_rate_limit', 10);
        $attemptLimit = is_numeric($maxAttempts) ? max(1, (int) $maxAttempts) : 10;
        if (RateLimiter::tooManyAttempts($rateKey, $attemptLimit)) {
            return response('Too Many Requests', Response::HTTP_TOO_MANY_REQUESTS)
                ->header('Retry-After', (string) RateLimiter::availableIn($rateKey))
                ->header('Cache-Control', 'no-store');
        }
        $user = is_string($email) && is_string($token)
            ? User::query()->where('email', $email)
                ->where('is_official_user', true)
                ->whereHas('calendarConnections')
                ->first()
            : null;

        $tokenUser = is_string($token) ? ApiTokenAuthenticator::findUserForCalDav($token) : null;
        if ($user === null
            || $tokenUser === null
            || $tokenUser->getKey() !== $user->getKey()
            || (LegacyApiTokenRotation::matchesLegacyCredential($user, $token)
                && LegacyApiTokenRotation::isRevoked($user))
            || ($user->two_factor_recovery_required_at ?? '') !== '') {
            RateLimiter::increment($rateKey, 60);
            $appName = config('app.name');
            $realm = is_string($appName) && $appName !== '' ? $appName : 'Pfarrplaner';

            return response('Unauthorized', Response::HTTP_UNAUTHORIZED)
                ->header('WWW-Authenticate', 'Basic realm="'.$realm.' DAV"')
                ->header('Cache-Control', 'no-store');
        }

        RateLimiter::clear($rateKey);
        Auth::guard()->setUser($user);
        $request->setUserResolver(static fn (): User => $user);

        /** @var Response $response */
        $response = $next($request);

        return $response;
    }
}
