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

namespace App\Http\Controllers;

use App\Http\Requests\TerminateSessionRequest;
use App\Models\People\User;
use App\Services\SessionRegistryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Bietet Benutzer:innen und Super-Administratoren Sitzungsverwaltung an.
 */
class SessionController extends Controller
{
    /**
     * Erzeugt den Controller mit dem Registrierungsdienst für Sitzungen.
     *
     * @param  SessionRegistryService  $registry  Dienst zum Auflisten und Beenden von Sitzungen.
     */
    public function __construct(private readonly SessionRegistryService $registry) {}

    /**
     * Zeigt die eigenen aktiven Sitzungen.
     *
     * @param  Request  $request  Aktuelle Anfrage.
     * @return InertiaResponse Ansicht der eigenen Sitzungen.
     */
    public function index(Request $request): InertiaResponse
    {
        $user = $this->authenticatedUser($request);

        return Inertia::render('Profile/Sessions', $this->sessionProps($user, $request));
    }

    /**
     * Beendet eine einzelne fremde Sitzung des eigenen Kontos.
     *
     * @param  TerminateSessionRequest  $request  Validierte Anfrage mit der Sitzungskennung.
     * @return RedirectResponse Umleitung zur Sitzungsliste.
     */
    public function destroy(TerminateSessionRequest $request): RedirectResponse
    {
        $user = $this->authenticatedUser($request);
        /** @var string $sessionId */
        $sessionId = $request->validated('session');

        if (! $this->registry->terminate($user, $sessionId, $request)) {
            return redirect()->route('user.sessions.index')
                ->withErrors(['session' => 'Die Sitzung konnte nicht beendet werden.']);
        }

        return redirect()->route('user.sessions.index')
            ->with('success', 'Die Sitzung wurde beendet.');
    }

    /**
     * Beendet alle fremden Sitzungen des eigenen Kontos.
     *
     * @param  Request  $request  Aktuelle Anfrage.
     * @return RedirectResponse Umleitung zur Sitzungsliste.
     */
    public function destroyAll(Request $request): RedirectResponse
    {
        $user = $this->authenticatedUser($request);
        $this->registry->terminateAll($user, $request, true);

        return redirect()->route('user.sessions.index')
            ->with('success', 'Alle anderen Sitzungen wurden beendet.');
    }

    /**
     * Zeigt die aktiven Sitzungen eines anderen Benutzerkontos.
     *
     * @param  Request  $request  Aktuelle Anfrage.
     * @param  User  $user  Zielkonto aus dem Routenparameter.
     * @return InertiaResponse Admin-Ansicht der Sitzungen.
     */
    public function adminIndex(Request $request, User $user): InertiaResponse
    {
        $actor = $this->authenticatedUser($request);
        Gate::forUser($actor)->authorize('manageAccount', $user);

        return Inertia::render('Admin/User/Sessions', [
            ...$this->sessionProps($user, $request),
            'user' => [
                'id' => $user->getKey(),
                'name' => $user->name,
            ],
        ]);
    }

    /**
     * Beendet eine einzelne Sitzung eines anderen Benutzerkontos.
     *
     * @param  TerminateSessionRequest  $request  Validierte Anfrage mit der Sitzungskennung.
     * @param  User  $user  Zielkonto aus dem Routenparameter.
     * @return RedirectResponse Umleitung zur Admin-Sitzungsliste.
     */
    public function adminDestroy(TerminateSessionRequest $request, User $user): RedirectResponse
    {
        $actor = $this->authenticatedUser($request);
        Gate::forUser($actor)->authorize('manageAccount', $user);
        /** @var string $sessionId */
        $sessionId = $request->validated('session');

        if (! $this->registry->terminate($user, $sessionId, $request)) {
            return redirect()->route('admin.user.sessions.index', $user)
                ->withErrors(['session' => 'Die Sitzung konnte nicht beendet werden.']);
        }

        return redirect()->route('admin.user.sessions.index', $user)
            ->with('success', 'Die Sitzung wurde beendet.');
    }

    /**
     * Beendet alle Sitzungen eines anderen Benutzerkontos.
     *
     * @param  Request  $request  Aktuelle Anfrage.
     * @param  User  $user  Zielkonto aus dem Routenparameter.
     * @return RedirectResponse Umleitung zur Admin-Sitzungsliste.
     */
    public function adminDestroyAll(Request $request, User $user): RedirectResponse
    {
        $actor = $this->authenticatedUser($request);
        Gate::forUser($actor)->authorize('manageAccount', $user);
        $this->registry->terminateAll($user, $request, false);

        return redirect()->route('admin.user.sessions.index', $user)
            ->with('success', 'Alle Sitzungen des Kontos wurden beendet.');
    }

    /**
     * Liefert die gemeinsamen Inertia-Parameter für die Sitzungsansichten.
     *
     * @param  User  $user  Konto, dessen Sitzungen dargestellt werden.
     * @param  Request  $request  Aktuelle Anfrage.
     * @return array<string, mixed> Inertia-Parameter ohne authentifizierungsrelevante Rohdaten.
     */
    private function sessionProps(User $user, Request $request): array
    {
        $configured = config('session.max_concurrent_sessions');

        return [
            'sessions' => $this->registry->list($user, $request),
            'supported' => $this->registry->isSupported(),
            'maxConcurrent' => is_numeric($configured) ? (int) $configured : 3,
        ];
    }

    /**
     * Stellt sicher, dass nur angemeldete Benutzer:innen die Ansichten erreichen.
     *
     * @param  Request  $request  Aktuelle Anfrage.
     * @return User Angemeldetes Benutzerkonto.
     */
    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
