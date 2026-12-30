<?php

namespace App\Http\Middleware;

use App\Http\Middleware\Support\LegacyApiTokenRotation;
use App\Models\People\User;
use App\Services\ApiTokenAuthenticator;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Authenticate CalDAV Basic credentials with the dedicated API token, never a legacy password. */
class AuthenticateDavApiToken
{
    /** Require a valid API token for a calendar-enabled official account. */
    public function handle(Request $request, Closure $next): Response
    {
        $email = $request->getUser();
        $token = $request->getPassword();
        $user = is_string($email) && is_string($token)
            ? User::query()->where('email', $email)
                ->where('is_official_user', true)
                ->whereHas('calendarConnections')
                ->first()
            : null;

        $tokenUser = ApiTokenAuthenticator::findUser($token);
        if ($user === null
            || $tokenUser === null
            || $tokenUser->getKey() !== $user->getKey()
            || (LegacyApiTokenRotation::matchesLegacyCredential($user, $token)
                && LegacyApiTokenRotation::isRevoked($user))
            || ($user->two_factor_recovery_required_at ?? '') !== '') {
            $appName = config('app.name');

            return response('Unauthorized', Response::HTTP_UNAUTHORIZED)
                ->header('WWW-Authenticate', 'Basic realm="'.(is_string($appName) ? $appName : '').' DAV"');
        }

        Auth::guard()->setUser($user);

        /** @var Response $response */
        $response = $next($request);

        return $response;
    }
}
