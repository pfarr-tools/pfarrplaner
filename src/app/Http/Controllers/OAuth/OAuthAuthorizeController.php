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

namespace App\Http\Controllers\OAuth;

use App\GraphQL\Auth\GraphqlScope;
use App\GraphQL\Auth\OAuthAuthorizationService;
use App\GraphQL\Auth\OAuthError;
use App\Http\Controllers\Controller;
use App\Models\People\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Bildet die Zustimmungsseite und den Redirect des OAuth-Authorization-Code-Flows.
 */
final class OAuthAuthorizeController extends Controller
{
    /**
     * Erzeugt den Controller mit Autorisierungsdienst.
     */
    public function __construct(private readonly OAuthAuthorizationService $authorization) {}

    /**
     * Zeigt die Zustimmungsseite für eine validierte Anfrage.
     */
    public function show(Request $request): Response|RedirectResponse
    {
        /** @var array<string, mixed> $parameters */
        $parameters = $request->query();
        try {
            $validated = $this->authorization->validateRequest($parameters);
        } catch (OAuthError $error) {
            return $this->handleError($error, $parameters);
        }
        $descriptions = GraphqlScope::descriptions();
        $scopes = [];
        foreach ($validated->scopes as $scope) {
            $scopes[] = [
                'value' => $scope,
                'description' => $descriptions[$scope] ?? '',
            ];
        }

        return Inertia::render('OAuth/Authorize', [
            'clientId' => $validated->client->client_id,
            'clientName' => $validated->client->displayName(),
            'redirectUri' => $validated->redirectUri,
            'scopes' => $scopes,
            'state' => $validated->state,
            'codeChallenge' => $validated->codeChallenge,
            'codeChallengeMethod' => $validated->codeChallengeMethod,
        ]);
    }

    /**
     * Bestätigt oder lehnt eine Autorisierungsanfrage ab und leitet zum Client zurück.
     */
    public function approve(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        /** @var array<string, mixed> $parameters */
        $parameters = $request->all();
        try {
            $validated = $this->authorization->validateRequest($parameters);
        } catch (OAuthError $error) {
            return $this->redirectError($error, $parameters);
        }
        $decision = $request->input('decision');
        if ($decision !== 'approve') {
            $this->authorization->logAuthorizationDenied($validated, $user);
            $query = ['error' => OAuthError::ACCESS_DENIED];
            if ($validated->state !== null) {
                $query['state'] = $validated->state;
            }

            return redirect()->away($this->authorization->redirectUrl($validated->redirectUri, $query));
        }
        try {
            $code = $this->authorization->issueCode($validated, $user);
        } catch (OAuthError $error) {
            return $this->redirectError($error, $parameters);
        }
        $query = ['code' => $code];
        if ($validated->state !== null) {
            $query['state'] = $validated->state;
        }

        return redirect()->away($this->authorization->redirectUrl($validated->redirectUri, $query));
    }

    /**
     * Behandelt Fehler vor der Anzeige der Zustimmungsseite.
     *
     * @param  array<string, mixed>  $parameters  Anfrageparameter.
     */
    private function handleError(OAuthError $error, array $parameters): RedirectResponse
    {
        $this->authorization->logAuthorizationFailure($error, $this->optionalParameter($parameters, 'client_id'));
        if ($error->redirectUri !== null) {
            $query = ['error' => $error->error];
            if ($error->state !== null) {
                $query['state'] = $error->state;
            }

            return redirect()->away($this->authorization->redirectUrl($error->redirectUri, $query));
        }

        abort(400, 'Die Autorisierungsanfrage ist ungültig.');
    }

    /**
     * Leitet einen Fehler zum validierten Client zurück, sofern möglich.
     *
     * @param  array<string, mixed>  $parameters  Anfrageparameter.
     */
    private function redirectError(OAuthError $error, array $parameters): RedirectResponse
    {
        $this->authorization->logAuthorizationFailure($error, $this->optionalParameter($parameters, 'client_id'));
        if ($error->redirectUri === null) {
            abort($error->httpStatus, $error->getMessage());
        }
        $query = ['error' => $error->error];
        if ($error->state !== null) {
            $query['state'] = $error->state;
        }

        return redirect()->away($this->authorization->redirectUrl($error->redirectUri, $query));
    }

    /**
     * Liest einen optionalen Textparameter ohne Typannahme.
     *
     * @param  array<string, mixed>  $parameters  Anfrageparameter.
     */
    private function optionalParameter(array $parameters, string $key): ?string
    {
        $value = $parameters[$key] ?? null;

        return is_string($value) ? $value : null;
    }
}
