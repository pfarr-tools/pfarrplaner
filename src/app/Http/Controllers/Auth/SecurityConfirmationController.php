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

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\SecurityConfirmationRequest;
use App\Models\People\User;
use App\Services\SecurityReauthenticationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Stellt die erneute Bestätigung vor sicherheitsrelevanten Kontoänderungen bereit.
 */
class SecurityConfirmationController extends Controller
{
    /**
     * Zeigt den Bestätigungsdialog ohne Weitergabe von Authentifizierungsgeheimnissen.
     *
     * @param  Request  $request  Aktuelle Anfrage.
     * @return InertiaResponse Bestätigungsseite.
     */
    public function show(Request $request): InertiaResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return Inertia::render('Profile/ConfirmSecurity', [
            'twoFactorEnabled' => $user->hasTwoFactorEnabled(),
        ]);
    }

    /**
     * Bestätigt die Identität mit einem vorhandenen TOTP- oder Recovery-Code.
     *
     * @param  SecurityConfirmationRequest  $request  Validierte Anfrage mit dem Code.
     * @param  SecurityReauthenticationService  $reauthentication  Dienst für die Frischheitsprüfung.
     * @return RedirectResponse Umleitung zurück zum Profil.
     */
    public function confirm(
        SecurityConfirmationRequest $request,
        SecurityReauthenticationService $reauthentication,
    ): RedirectResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        /** @var array{code: string} $validated */
        $validated = $request->validated();
        if (! $reauthentication->confirmWithCode($request, $user, $validated['code'])) {
            return back()->withErrors([
                'code' => 'Der Sicherheitscode ist ungültig oder nicht mehr verfügbar.',
            ]);
        }

        return redirect()->route('user.profile', ['tab' => 'security'])
            ->with('success', 'Die Identität wurde für sicherheitsrelevante Änderungen bestätigt.');
    }
}
