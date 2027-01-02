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

use Illuminate\Support\Facades\RateLimiter;

/**
 * Kostenbasierte Ratenbegrenzung je Client und handelnder Identität.
 */
final class GraphqlRateLimiter
{
    /**
     * Prüft und verbraucht Komplexitätskosten für einen Zugang.
     *
     * @return array{limited: bool, limit: int, remaining: int, retryAfter: int, reset: int}
     */
    public function consume(GraphqlAuthContext $auth, int $cost): array
    {
        $limit = config('graphql.limits.rate_limit_max_cost', 10000);
        $window = config('graphql.limits.rate_limit_window_seconds', 60);
        $maxCost = is_numeric($limit) ? max(0, (int) $limit) : 10000;
        $windowSeconds = is_numeric($window) ? max(1, (int) $window) : 60;
        if ($maxCost === 0) {
            return [
                'limited' => false,
                'limit' => 0,
                'remaining' => 0,
                'retryAfter' => 0,
                'reset' => time() + $windowSeconds,
            ];
        }
        $key = 'graphql|'.hash('sha256', implode('|', [
            $auth->client->client_id ?? 'personal',
            $auth->subjectKey(),
        ]));
        $attemptsValue = RateLimiter::attempts($key);
        $attempts = is_numeric($attemptsValue) ? max(0, (int) $attemptsValue) : 0;
        $normalizedCost = max(1, $cost);
        if ($attempts + $normalizedCost > $maxCost) {
            $retryAfter = max(1, (int) RateLimiter::availableIn($key));

            return [
                'limited' => true,
                'limit' => $maxCost,
                'remaining' => max(0, $maxCost - $attempts),
                'retryAfter' => $retryAfter,
                'reset' => time() + $retryAfter,
            ];
        }
        RateLimiter::increment($key, $windowSeconds, $normalizedCost);
        $remaining = max(0, $maxCost - ($attempts + $normalizedCost));
        $retryAfter = max(1, (int) RateLimiter::availableIn($key));

        return [
            'limited' => false,
            'limit' => $maxCost,
            'remaining' => $remaining,
            'retryAfter' => $retryAfter,
            'reset' => time() + $retryAfter,
        ];
    }
}
