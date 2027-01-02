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
use App\GraphQL\Auth\OAuthClientService;
use App\GraphQL\Auth\OAuthTokenService;
use App\Http\Controllers\Controller;
use App\Models\OAuthAccessToken;
use App\Models\OAuthClient;
use App\Models\Organization;
use App\Models\People\User;
use App\Services\OrganizationAccessService;
use App\Services\SecurityEventLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Verwaltet persönliche OAuth-Clients, organisationsbezogene Integrationen und eigene Grants.
 */
final class OAuthClientController extends Controller
{
    /**
     * Erzeugt den Controller mit Client-, Token-, Organisations- und Auditdiensten.
     */
    public function __construct(
        private readonly OAuthClientService $clients,
        private readonly OAuthTokenService $tokens,
        private readonly OrganizationAccessService $organizationAccess,
        private readonly SecurityEventLogger $audit,
    ) {}

    /**
     * Zeigt persönliche Clients, verwaltbare Organisationsintegrationen und eigene Grants.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $personalClients = OAuthClient::query()
            ->where('created_by_user_id', $user->getKey())
            ->whereNull('organization_id')
            ->orderBy('name')
            ->get();
        $organizations = [];
        $organizationClients = [];
        foreach (Organization::query()->orderBy('name')->get() as $organization) {
            if (! $this->organizationAccess->canAdminister($user, $organization)) {
                continue;
            }
            $organizations[] = [
                'id' => $organization->getKey(),
                'name' => $organization->name,
                'type' => $organization->type,
            ];
            foreach (OAuthClient::query()
                ->where('organization_id', $organization->getKey())
                ->orderBy('name')
                ->get() as $client) {
                $organizationClients[] = $this->clientData($client, $organization->name);
            }
        }
        $personal = [];
        foreach ($personalClients as $client) {
            $personal[] = $this->clientData($client, null);
        }
        $grants = [];
        foreach (OAuthAccessToken::query()
            ->where('user_id', $user->getKey())
            ->with('client')
            ->orderByDesc('created_at')
            ->get() as $token) {
            $grants[] = [
                'id' => $token->getKey(),
                'client_name' => $token->client instanceof OAuthClient ? $token->client->name : 'Unbekannter Client',
                'scopes' => $this->stringList($token->scopes),
                'created_at' => $token->created_at->toIso8601String(),
                'expires_at' => $token->expires_at->toIso8601String(),
                'revoked_at' => $token->revoked_at?->toIso8601String(),
            ];
        }
        $secret = $request->session()->get('oauth_client_secret');

        return Inertia::render('Integrations', [
            'personalClients' => $personal,
            'organizationClients' => $organizationClients,
            'organizations' => $organizations,
            'grants' => $grants,
            'availableScopes' => GraphqlScope::descriptions(),
            'plainSecret' => is_string($secret) ? $secret : null,
        ]);
    }

    /**
     * Registriert einen persönlichen oder organisationsgebundenen OAuth-Client.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'client_type' => ['required', Rule::in(['public', 'confidential'])],
            'redirect_uris' => ['nullable', 'string', 'max:4000'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['string', Rule::in(GraphqlScope::values())],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
        ]);
        $scopes = $this->stringList($validated['scopes'] ?? []);
        $organizationId = $validated['organization_id'] ?? null;
        $name = $this->scalarString($validated['name'] ?? '');
        $redirectUrisText = $this->scalarString($validated['redirect_uris'] ?? '');
        $clientType = $this->scalarString($validated['client_type'] ?? 'confidential');
        $registration = null;
        $clientError = null;
        try {
            if (is_int($organizationId) || is_string($organizationId)) {
                $organization = Organization::query()->find($organizationId);
                if (! $organization instanceof Organization) {
                    throw ValidationException::withMessages(['organization_id' => 'Organisation wurde nicht gefunden.']);
                }
                $registration = $this->clients->registerOrganizationClient(
                    $user,
                    $organization,
                    $name,
                    $scopes,
                    OAuthClientService::AUTH_METHOD_BASIC,
                );
            } else {
                $redirectUris = $this->splitLines($redirectUrisText);
                $registration = $this->clients->registerUserClient(
                    $user,
                    $name,
                    $redirectUris,
                    $scopes,
                    $clientType === 'public'
                        ? OAuthClientService::AUTH_METHOD_NONE
                        : OAuthClientService::AUTH_METHOD_BASIC,
                );
            }
        } catch (\InvalidArgumentException $exception) {
            $clientError = $exception->getMessage();
        }
        if ($clientError !== null) {
            throw ValidationException::withMessages(['client' => $clientError]);
        }
        if ($registration === null) {
            throw ValidationException::withMessages(['client' => 'Client konnte nicht registriert werden.']);
        }
        $this->auditClientUpdate(SecurityEventLogger::EVENT_OAUTH_CLIENT_REGISTERED, $user, $registration->client);
        $redirect = redirect()->route('oauth.clients.index');
        if ($registration->plainSecret !== null) {
            $redirect = $redirect->with('oauth_client_secret', $registration->plainSecret);
        }

        return $redirect;
    }

    /**
     * Rotiert das Secret eines verwalteten Clients.
     */
    public function rotateSecret(Request $request, OAuthClient $oauthClient): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        try {
            $registration = $this->clients->rotateSecret($user, $oauthClient);
        } catch (\InvalidArgumentException $exception) {
            abort(403, $exception->getMessage());
        }
        $this->auditClientUpdate(SecurityEventLogger::EVENT_OAUTH_CLIENT_UPDATED, $user, $oauthClient);

        return redirect()->route('oauth.clients.index')
            ->with('oauth_client_secret', $registration->plainSecret);
    }

    /**
     * Widerruft einen verwalteten Client und alle zugehörigen Tokens.
     */
    public function destroy(Request $request, OAuthClient $oauthClient): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        try {
            $this->clients->deactivate($user, $oauthClient);
        } catch (\InvalidArgumentException $exception) {
            abort(403, $exception->getMessage());
        }
        $this->auditClientUpdate(SecurityEventLogger::EVENT_OAUTH_CLIENT_UPDATED, $user, $oauthClient);

        return redirect()->route('oauth.clients.index');
    }

    /**
     * Widerruft einen eigenen OAuth-Grant.
     */
    public function revokeGrant(Request $request, OAuthAccessToken $accessToken): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $ownedToken = OAuthAccessToken::query()
            ->where('user_id', $user->getKey())
            ->whereKey($accessToken->getKey())
            ->first();
        abort_unless($ownedToken instanceof OAuthAccessToken, 404);
        try {
            $this->tokens->revokeUserToken($user, $ownedToken);
        } catch (\InvalidArgumentException) {
            abort(404);
        }

        return redirect()->route('oauth.clients.index');
    }

    /**
     * Bereitet einen Client für die Inertia-Ausgabe auf.
     *
     * @return array<string, mixed>
     */
    private function clientData(OAuthClient $client, ?string $organizationName): array
    {
        return [
            'id' => $client->getKey(),
            'client_id' => $client->client_id,
            'name' => $client->name,
            'organization_name' => $organizationName,
            'auth_method' => is_string($client->token_endpoint_auth_method) ? $client->token_endpoint_auth_method : '',
            'grant_types' => $client->allowedGrantTypes(),
            'redirect_uris' => $client->allowedRedirectUris(),
            'scopes' => $client->allowedScopes(),
            'active' => $client->isUsable(),
            'created_at' => $client->created_at->toIso8601String(),
            'secret_rotated_at' => $client->secret_rotated_at?->toIso8601String(),
        ];
    }

    /**
     * Protokolliert Clientänderungen ohne Secret- oder Tokenwerte.
     */
    private function auditClientUpdate(string $event, User $user, OAuthClient $client): void
    {
        $this->audit->log(
            $event,
            SecurityEventLogger::OUTCOME_SUCCESS,
            [
                'actor_ref' => $this->audit->pseudonymousReference('actor', $this->scalarString($user->getKey())),
                'client_ref' => $this->audit->pseudonymousReference('client', (string) $client->client_id),
                'mechanism' => SecurityEventLogger::MECHANISM_OAUTH,
            ],
        );
    }

    /**
     * Teilt mehrzeilige oder kommagetrennte Redirect-URIs auf.
     *
     * @return list<string>
     */
    private function splitLines(string $value): array
    {
        $parts = preg_split('/[\r\n,]+/', $value) ?: [];
        $result = [];
        foreach ($parts as $part) {
            $trimmed = trim($part);
            if ($trimmed !== '') {
                $result[] = $trimmed;
            }
        }

        return $result;
    }

    /**
     * Filtert eine gemischte Liste auf Stringwerte.
     *
     * @param  mixed  $values  Rohwerte.
     * @return list<string>
     */
    private function stringList(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }
        $result = [];
        foreach ($values as $value) {
            if (is_string($value)) {
                $result[] = $value;
            }
        }

        return $result;
    }

    /**
     * Wandelt einen skalaren Eingabewert sicher in Text um.
     */
    private function scalarString(mixed $value): string
    {
        return is_string($value) || is_int($value) ? (string) $value : '';
    }
}
