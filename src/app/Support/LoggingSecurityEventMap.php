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

namespace App\Support;

use App\Services\SecurityEventLogger;
use Illuminate\Http\Request;

/**
 * Ordnet HTTP-Antworten sicherheitsrelevante Ereignisse des festen Katalogs zu.
 *
 * Die Zuordnung ist bewusst auf Anmelde- und Verwaltungsrouten begrenzt, damit
 * normative Ablehnungen nicht ungefiltert in die Protokolle gelangen. Jede
 * Rate-Limit-Ablehnung wird unabhängig von der Route erfasst.
 */
final class LoggingSecurityEventMap
{
    /**
     * Antwortstatus je Route, der ein Sicherheitsereignis bedeutet.
     *
     * @var array<string, array<int, array{event: string, outcome: string, reason: string, mechanism: string}>>
     */
    private const RESPONSE_RULES = [
        'passkey.login' => [
            422 => [
                'event' => SecurityEventLogger::EVENT_LOGIN_FAILURE,
                'outcome' => SecurityEventLogger::OUTCOME_FAILURE,
                'reason' => SecurityEventLogger::REASON_VERIFICATION_FAILED,
                'mechanism' => SecurityEventLogger::MECHANISM_PASSKEY,
            ],
        ],
        'login.link.request' => [
            422 => [
                'event' => SecurityEventLogger::EVENT_CONTROL_VALIDATION,
                'outcome' => SecurityEventLogger::OUTCOME_BLOCKED,
                'reason' => SecurityEventLogger::REASON_VALIDATION_FAILED,
                'mechanism' => SecurityEventLogger::MECHANISM_EMAIL_LINK,
            ],
        ],
        'login.link.confirm' => [
            422 => [
                'event' => SecurityEventLogger::EVENT_CONTROL_BUSINESS_LOGIC,
                'outcome' => SecurityEventLogger::OUTCOME_BLOCKED,
                'reason' => SecurityEventLogger::REASON_LINK_REJECTED,
                'mechanism' => SecurityEventLogger::MECHANISM_EMAIL_LINK,
            ],
        ],
        'login.challenge.verify' => [
            422 => [
                'event' => SecurityEventLogger::EVENT_LOGIN_FAILURE,
                'outcome' => SecurityEventLogger::OUTCOME_FAILURE,
                'reason' => SecurityEventLogger::REASON_CODE_REJECTED,
                'mechanism' => SecurityEventLogger::MECHANISM_TOTP,
            ],
        ],
        'user.two-factor.recover' => [
            403 => [
                'event' => SecurityEventLogger::EVENT_CONTROL_AUTHORIZATION,
                'outcome' => SecurityEventLogger::OUTCOME_BLOCKED,
                'reason' => SecurityEventLogger::REASON_AUTHORIZATION_DENIED,
                'mechanism' => SecurityEventLogger::MECHANISM_ADMIN_LINK,
            ],
            422 => [
                'event' => SecurityEventLogger::EVENT_CONTROL_VALIDATION,
                'outcome' => SecurityEventLogger::OUTCOME_BLOCKED,
                'reason' => SecurityEventLogger::REASON_VALIDATION_FAILED,
                'mechanism' => SecurityEventLogger::MECHANISM_ADMIN_LINK,
            ],
        ],
        'csp-report' => [
            413 => [
                'event' => SecurityEventLogger::EVENT_CONTROL_VALIDATION,
                'outcome' => SecurityEventLogger::OUTCOME_BLOCKED,
                'reason' => SecurityEventLogger::REASON_BUSINESS_RULE,
                'mechanism' => SecurityEventLogger::MECHANISM_UNKNOWN,
            ],
        ],
    ];

    /**
     * Ermittelt das Anmeldeverfahren aus der Route der Anfrage.
     *
     * @param  Request  $request  Anfrage mit optionaler Route
     * @return string Verfahrenscode aus dem Katalog von `SecurityEventLogger`
     */
    public static function mechanismForRoute(Request $request): string
    {
        $route = $request->route()?->getName();
        if (! is_string($route)) {
            return SecurityEventLogger::MECHANISM_UNKNOWN;
        }

        return match ($route) {
            'passkey.login' => SecurityEventLogger::MECHANISM_PASSKEY,
            'login.link.confirm', 'login.link.request' => SecurityEventLogger::MECHANISM_EMAIL_LINK,
            'login.challenge.verify' => SecurityEventLogger::MECHANISM_TOTP,
            'user.two-factor.recover' => SecurityEventLogger::MECHANISM_ADMIN_LINK,
            'login.demo' => SecurityEventLogger::MECHANISM_DEMO,
            default => SecurityEventLogger::MECHANISM_SESSION,
        };
    }

    /**
     * Ermittelt das Sicherheitsereignis zu einer HTTP-Antwort.
     *
     * @param  Request  $request  Anfrage, die zur Antwort geführt hat
     * @param  int  $status  HTTP-Status der Antwort
     * @return array{event: string, outcome: string, reason: string, mechanism: string}|null Ereignis oder null bei normaler Antwort
     */
    public static function forResponse(Request $request, int $status): ?array
    {
        if ($status === 429) {
            return [
                'event' => SecurityEventLogger::EVENT_CONTROL_RATE_LIMIT,
                'outcome' => SecurityEventLogger::OUTCOME_BLOCKED,
                'reason' => SecurityEventLogger::REASON_RATE_LIMITED,
                'mechanism' => self::mechanismForRoute($request),
            ];
        }

        $route = $request->route()?->getName();
        if (! is_string($route)) {
            return null;
        }

        if (isset(self::RESPONSE_RULES[$route][$status])) {
            return self::RESPONSE_RULES[$route][$status];
        }

        if (str_starts_with($route, 'user.passkeys.') && in_array($status, [403, 422], true)) {
            return [
                'event' => $status === 403
                    ? SecurityEventLogger::EVENT_CONTROL_AUTHORIZATION
                    : SecurityEventLogger::EVENT_CONTROL_VALIDATION,
                'outcome' => SecurityEventLogger::OUTCOME_BLOCKED,
                'reason' => $status === 403
                    ? SecurityEventLogger::REASON_AUTHORIZATION_DENIED
                    : SecurityEventLogger::REASON_VALIDATION_FAILED,
                'mechanism' => SecurityEventLogger::MECHANISM_PASSKEY,
            ];
        }

        return null;
    }
}
