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

namespace App\Services;

use App\Models\People\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Setzt Sitzungsrichtlinien vor dem Aufruf einer Controller-Aktion um.
 *
 * Der Dienst wird zentral aus der Basisklasse aller Web-Controller aufgerufen.
 * So gilt die absolute Lebensdauer auch für Anfragen ohne eigens registrierte
 * Middleware, und sicherheitsrelevante Änderungen benötigen keine Änderung
 * einzelner Controller-Aktionen.
 */
class SessionPolicyService
{
    /**
     * Routen mit sicherheitsrelevanten Änderungen und ihren Prüfmodus.
     *
     * Der Wert 'email' bedeutet, dass nur bei einer tatsächlichen Änderung der
     * E-Mail-Adresse eine frische Bestätigung nötig ist.
     *
     * @var array<string, string|null>
     */
    private const SENSITIVE_ROUTES = [
        'user.profile.save' => 'email',
        'user.two-factor.start' => null,
        'user.two-factor.confirm' => null,
        'user.two-factor.disable' => null,
        'user.passkeys.store' => null,
        'user.passkeys.rename' => null,
        'user.passkeys.destroy' => null,
        'user.sessions.destroy' => null,
        'user.sessions.destroy-all' => null,
        'admin.user.sessions.destroy' => null,
        'admin.user.sessions.destroy-all' => null,
    ];

    /**
     * Erzeugt den Richtliniendienst für Sitzungsablauf und Re-Authentifizierung.
     *
     * @param  SessionRegistryService  $registry  Registrierung aktiver Sitzungen.
     * @param  SecurityReauthenticationService  $reauthentication  Dienst für die erneute Bestätigung.
     */
    public function __construct(
        private readonly SessionRegistryService $registry,
        private readonly SecurityReauthenticationService $reauthentication,
    ) {}

    /**
     * Prüft die Sitzung und gibt gegebenenfalls eine Antwort statt der Aktion zurück.
     *
     * @param  Request  $request  Aktuelle Anfrage.
     * @return Response|null Antwort bei Abbruch oder Umleitung, sonst null.
     */
    public function enforce(Request $request): ?Response
    {
        if (! $request->hasSession() || ! Auth::guard('web')->check()) {
            return null;
        }

        $user = Auth::guard('web')->user();
        if (! $user instanceof User) {
            return null;
        }

        $this->registry->initialize($request, $user);

        if ($this->registry->absoluteLifetimeExpired($request)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->with('status', 'Die Sitzung war zu lange aktiv. Bitte melde dich erneut an.');
        }

        $routeName = $request->route()?->getName();
        if (! is_string($routeName) || ! array_key_exists($routeName, self::SENSITIVE_ROUTES)) {
            return null;
        }

        if (! $this->requiresConfirmation($request, $user, $routeName)) {
            return null;
        }

        if ($request->session()->has('adminUserSwitchBack')) {
            abort(Response::HTTP_FORBIDDEN, 'In einer vertretenen Sitzung dürfen keine Sicherheitsänderungen vorgenommen werden.');
        }

        if ($this->reauthentication->isFresh($request, $user)) {
            return null;
        }

        if ($request->expectsJson() || $request->is('api/*') || $request->is('extranet/*')) {
            throw new HttpException(
                Response::HTTP_LOCKED,
                'Für sicherheitsrelevante Änderungen ist eine erneute Bestätigung erforderlich.'
            );
        }

        return redirect()->route('security.confirm');
    }

    /**
     * Prüft, ob für die aufgerufene Route tatsächlich eine Bestätigung nötig ist.
     *
     * @param  Request  $request  Aktuelle Anfrage.
     * @param  User  $user  Angemeldetes Benutzerkonto.
     * @param  string  $routeName  Name der aufgerufenen Route.
     * @return bool True, wenn die Änderung eine frische Bestätigung verlangt.
     */
    private function requiresConfirmation(Request $request, User $user, string $routeName): bool
    {
        if (self::SENSITIVE_ROUTES[$routeName] !== 'email') {
            return true;
        }

        $email = $request->input('email');
        if (! is_string($email) || trim($email) === '') {
            return false;
        }

        return mb_strtolower(trim($email)) !== mb_strtolower(trim((string) $user->email));
    }
}
