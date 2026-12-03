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
 *
 *
 * Pfarrplaner is based on the Laravel framework (https://laravel.com).
 * This file may contain code created by Laravel's scaffolding functions.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vertrauenswürdige Proxies und Forwarded-Headers für die Anwendung.
 *
 * Es werden ausschließlich konkrete IP-Adressen oder CIDR-Blöcke übernommen.
 * Der historische Wert `TRUST_PROXY=*` wird verworfen und nie als Vertrauen
 * aller Proxies ausgewertet; ohne gültige Konfiguration greift eine feste
 * Liste interner Proxy-Netze. Zusätzlich wird ein clientseitig gesetzter
 * RFC-7239-Header `Forwarded` entfernt.
 */
class TrustProxies extends Middleware
{
    /** Sichere Auffangliste, wenn keine konkreten Proxies konfiguriert sind. */
    private const DEFAULT_PROXIES = ['127.0.0.1', '::1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16'];

    /**
     * The trusted proxies for this application.
     *
     * @var array<int, string>|string|null
     */
    protected $proxies = ['127.0.0.1'];

    /**
     * The headers that should be used to detect proxies.
     *
     * @var int
     */
    protected $headers = Request::HEADER_X_FORWARDED_FOR |
        Request::HEADER_X_FORWARDED_HOST |
        Request::HEADER_X_FORWARDED_PORT |
        Request::HEADER_X_FORWARDED_PROTO |
        Request::HEADER_X_FORWARDED_AWS_ELB;

    /**
     * Übernimmt ausschließlich gültige, konkrete Proxy-Adressen.
     *
     * @return void
     */
    public function __construct()
    {
        $configured = $this->parseProxies(config('octane.trusted_proxies', ''));
        $legacy = $this->parseProxies(config('octane.trust_proxies', ''));

        $proxies = array_values(array_unique(array_merge($configured, $legacy)));
        $this->proxies = $proxies !== [] ? $proxies : self::DEFAULT_PROXIES;
    }

    /**
     * Entfernt einen vom Client gesetzten `Forwarded`-Header.
     *
     * @param  Request  $request  Eingehende Anfrage.
     * @param  Closure(Request): Response  $next  Nächste Middleware.
     *
     * @param-immediately-invoked-callable $next Middleware wird in dieser Methode direkt aufgerufen
     *
     * @return mixed Antwort der nachgelagerten Middleware.
     */
    public function handle(Request $request, Closure $next)
    {
        if ($request->headers->has('Forwarded')) {
            $request->headers->remove('Forwarded');
            $request->server->remove('HTTP_FORWARDED');
        }

        return parent::handle($request, $next);
    }

    /**
     * Wandelt eine kommaseparierte Liste in gültige Proxy-Adressen um.
     *
     * @param  mixed  $value  Konfigurierte Liste oder Einzelwert.
     * @return list<string> Gültige IP-Adressen und CIDR-Blöcke.
     */
    private function parseProxies(mixed $value): array
    {
        if (is_string($value)) {
            $items = explode(',', $value);
        } elseif (is_array($value)) {
            $items = $value;
        } else {
            return [];
        }

        $proxies = [];
        foreach ($items as $item) {
            if (! is_string($item)) {
                continue;
            }

            $candidate = trim($item);
            if ($this->isValidProxy($candidate)) {
                $proxies[] = $candidate;
            }
        }

        return $proxies;
    }

    /**
     * Prüft einen Proxy-Eintrag als IP-Adresse oder CIDR-Block.
     *
     * @param  string  $candidate  Zu prüfender Eintrag.
     * @return bool True bei einer konkreten IPv4-/IPv6-Adresse mit gültiger Präfixlänge.
     */
    private function isValidProxy(string $candidate): bool
    {
        if ($candidate === '' || str_contains($candidate, '*')) {
            return false;
        }

        if (! str_contains($candidate, '/')) {
            return filter_var($candidate, FILTER_VALIDATE_IP) !== false;
        }

        $parts = explode('/', $candidate, 2);
        $ip = $parts[0];
        $prefix = $parts[1] ?? '';

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        $prefixLength = filter_var($prefix, FILTER_VALIDATE_INT);
        $maximum = str_contains($ip, ':') ? 128 : 32;

        return is_int($prefixLength) && $prefixLength >= 0 && $prefixLength <= $maximum;
    }
}
