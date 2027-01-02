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

use Illuminate\Support\Facades\Cache;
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
        $maxCost = is_numeric($limit) ? max(0, (int) $limit) : 10000;
        $window = $this->windowSeconds();
        if ($maxCost === 0) {
            return $this->unlimitedResult($window);
        }
        $key = 'graphql|'.hash('sha256', implode('|', [
            $auth->client->client_id ?? 'personal',
            $auth->subjectKey(),
        ]));

        return $this->consumeKey($key, max(1, $cost), $maxCost, $window);
    }

    /**
     * Zählt ein fehlgeschlagenes oder ungültiges Ereignis atomar je Bucket und Subjekt.
     *
     * @return array{limited: bool, limit: int, remaining: int, retryAfter: int, reset: int}
     */
    public function consumeInvalidAttempt(string $bucket, string $subject): array
    {
        $configKey = match ($bucket) {
            'authentication' => 'graphql.limits.rate_limit_unauthenticated_max',
            'invalid_request' => 'graphql.limits.rate_limit_invalid_request_max',
            default => 'graphql.limits.rate_limit_invalid_request_max',
        };
        $limit = config($configKey, 60);
        $max = is_numeric($limit) ? max(0, (int) $limit) : 60;
        $window = $this->windowSeconds();
        if ($max === 0) {
            return $this->unlimitedResult($window);
        }
        $key = 'graphql|invalid|'.$bucket.'|'.hash('sha256', $subject);

        return $this->consumeKey($key, 1, $max, $window);
    }

    /**
     * Führt Prüfung und Verbrauch unter einer verteilten Sperre atomar aus.
     *
     * @return array{limited: bool, limit: int, remaining: int, retryAfter: int, reset: int}
     */
    private function consumeKey(string $key, int $cost, int $maxCost, int $windowSeconds): array
    {
        $lockKey = 'graphql-rate-lock|'.hash('sha256', $key);
        $lock = Cache::lock($lockKey, 5);
        $deadline = microtime(true) + 5;
        while ($lock->get() !== true) {
            if (microtime(true) >= $deadline) {
                $window = $this->windowSeconds();

                return [
                    'limited' => true,
                    'limit' => $maxCost,
                    'remaining' => 0,
                    'retryAfter' => $window,
                    'reset' => time() + $window,
                ];
            }
            usleep(10_000);
        }

        try {
            $attemptsValue = RateLimiter::attempts($key);
            $attempts = is_numeric($attemptsValue) ? max(0, (int) $attemptsValue) : 0;
            if ($attempts + $cost > $maxCost) {
                $retryAfter = max(1, (int) RateLimiter::availableIn($key));

                return [
                    'limited' => true,
                    'limit' => $maxCost,
                    'remaining' => max(0, $maxCost - $attempts),
                    'retryAfter' => $retryAfter,
                    'reset' => time() + $retryAfter,
                ];
            }
            RateLimiter::increment($key, $windowSeconds, $cost);
            $remaining = max(0, $maxCost - ($attempts + $cost));
            $retryAfter = max(1, (int) RateLimiter::availableIn($key));

            return [
                'limited' => false,
                'limit' => $maxCost,
                'remaining' => $remaining,
                'retryAfter' => $retryAfter,
                'reset' => time() + $retryAfter,
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * Liefert das konfigurierte Zeitfenster in Sekunden.
     */
    private function windowSeconds(): int
    {
        $window = config('graphql.limits.rate_limit_window_seconds', 60);

        return is_numeric($window) ? max(1, (int) $window) : 60;
    }

    /**
     * Erzeugt ein Ergebnis für deaktivierte Begrenzungen.
     *
     * @return array{limited: bool, limit: int, remaining: int, retryAfter: int, reset: int}
     */
    private function unlimitedResult(int $windowSeconds): array
    {
        return [
            'limited' => false,
            'limit' => 0,
            'remaining' => 0,
            'retryAfter' => 0,
            'reset' => time() + $windowSeconds,
        ];
    }
}
