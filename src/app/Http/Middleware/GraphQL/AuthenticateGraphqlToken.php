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

namespace App\Http\Middleware\GraphQL;

use App\GraphQL\Auth\GraphqlAuthContext;
use App\GraphQL\Auth\GraphqlTokenAuthenticator;
use App\GraphQL\Support\GraphqlAuditLogger;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authentifiziert die externe GraphQL-API ausschließlich per Bearer-Token.
 *
 * Web-Sitzungen, Cookies, Legacy-`api_token` und Wildcard-Tokens werden bewusst
 * nicht akzeptiert. Die Authentifizierung arbeitet zustandslos und legt den
 * Kontext ausschließlich als Request-Attribut ab.
 */
final class AuthenticateGraphqlToken
{
    public const REQUEST_ATTRIBUTE = 'graphql.authentication_context';

    /**
     * Erzeugt die Middleware mit Token-Authentifizierung und Auditlogger.
     */
    public function __construct(
        private readonly GraphqlTokenAuthenticator $tokens,
        private readonly GraphqlAuditLogger $audit,
    ) {}

    /**
     * Prüft den Bearer-Token und reicht den Kontext an den Controller weiter.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $context = $this->tokens->authenticate($request->bearerToken());
        if (! $context instanceof GraphqlAuthContext) {
            $this->audit->authenticationFailed();

            $response = new JsonResponse([
                'errors' => [[
                    'message' => 'Nicht authentifiziert.',
                    'extensions' => ['code' => 'UNAUTHENTICATED'],
                ]],
            ], 401, [
                'WWW-Authenticate' => 'Bearer realm="Pfarrplaner GraphQL"',
                'Cache-Control' => 'no-store, private',
                'Pragma' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
            ]);

            return $response;
        }
        $request->attributes->set(self::REQUEST_ATTRIBUTE, $context);

        /** @var Response $response */
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
