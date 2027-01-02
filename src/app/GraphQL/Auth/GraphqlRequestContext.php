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

namespace App\GraphQL\Auth;

/**
 * Request-isolierter Ausführungskontext für alle GraphQL-Resolver.
 *
 * Der Kontext wird je HTTP-Anfrage neu angelegt und enthält keine statischen
 * oder prozessweiten Caches. Damit bleiben Benutzer und Mandanten unter
 * Octane getrennt.
 */
final class GraphqlRequestContext
{
    /** @var array<string, mixed> Pro Anfrage zwischengespeicherte, bereits autorisierte Daten. */
    private array $requestCache = [];

    /**
     * Erzeugt den Kontext mit Authentifizierung, Zeitwächter und optionaler Client-IP.
     */
    public function __construct(
        public readonly GraphqlAuthContext $auth,
        public readonly GraphqlExecutionGuard $guard,
        public readonly string $clientIp = '',
    ) {}

    /**
     * Liest einen requestgebundenen Cachewert.
     */
    public function cached(string $key): mixed
    {
        return $this->requestCache[$key] ?? null;
    }

    /**
     * Schreibt einen requestgebundenen Cachewert.
     */
    public function remember(string $key, mixed $value): mixed
    {
        $this->requestCache[$key] = $value;

        return $value;
    }
}
