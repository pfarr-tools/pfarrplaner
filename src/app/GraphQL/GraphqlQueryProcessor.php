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

namespace App\GraphQL;

use App\GraphQL\Auth\GraphqlRateLimiter;
use App\GraphQL\Auth\GraphqlRequestContext;
use App\GraphQL\Support\GraphqlAuditLogger;
use App\GraphQL\Support\GraphqlLimitRule;
use App\GraphQL\Support\GraphqlProcessorResult;
use GraphQL\Error\Error;
use GraphQL\Error\SyntaxError;
use GraphQL\Executor\Complexity;
use GraphQL\Executor\Executor;
use GraphQL\Language\Parser;
use GraphQL\Language\Source;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\DisableIntrospection;
use GraphQL\Validator\Rules\QueryDepth;
use GraphQL\Validator\Rules\ValidationRule;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Führt GraphQL-Anfragen mit Payload-, Tiefen-, Komplexitäts-, Alias-, Zeit- und Ratenlimits aus.
 */
final class GraphqlQueryProcessor
{
    /**
     * Erzeugt den Prozessor mit Schemafabrik, Ratenbegrenzung und Audit.
     */
    public function __construct(
        private readonly GraphqlSchemaFactory $schemas,
        private readonly GraphqlRateLimiter $rateLimiter,
        private readonly GraphqlAuditLogger $audit,
    ) {}

    /**
     * Verarbeitet eine GraphQL-Anfrage und liefert eine HTTP-fertige Antwortstruktur.
     *
     * @param  array<string, mixed>|null  $variables  GraphQL-Variablen.
     */
    public function process(
        string $query,
        ?string $operationName,
        ?array $variables,
        GraphqlRequestContext $context,
    ): GraphqlProcessorResult {
        $maxPayloadValue = config('graphql.limits.max_payload_bytes', 32768);
        $maxPayload = is_numeric($maxPayloadValue) ? max(1, (int) $maxPayloadValue) : 32768;
        if (strlen($query) > $maxPayload) {
            return $this->rejectInvalidRequest($context, 'payload_too_large', 413, [
                'errors' => [[
                    'message' => 'Die Anfrage ist zu groß.',
                    'extensions' => ['code' => GraphqlError::CODE_PAYLOAD_TOO_LARGE],
                ]],
            ]);
        }
        $schema = $this->schemas->build();
        $maxTokens = max(1, $this->intConfig('graphql.limits.max_tokens', 8000));
        try {
            $document = Parser::parse(new Source($query, 'GraphQL'), [
                'maxTokens' => $maxTokens,
                'recursionLimit' => 200,
            ]);
        } catch (SyntaxError $error) {
            return $this->rejectInvalidRequest($context, 'parse_error', 400, [
                'errors' => [GraphqlErrorFormatter::format($error)],
            ]);
        }
        $validationErrors = DocumentValidator::validate(
            $schema,
            $document,
            $this->validationRules(),
            null,
            [
                'maxErrors' => $this->intConfig('graphql.limits.max_errors', 10),
                'maxFragmentWork' => $this->intConfig('graphql.limits.max_fragment_work', 20000),
                'maxFieldComparisonWork' => $this->intConfig('graphql.limits.max_field_comparison_work', 200000),
            ],
        );
        if ($validationErrors !== []) {
            return $this->rejectInvalidRequest($context, 'validation_failed', 400, [
                'errors' => array_map(static fn (Error $error): array => GraphqlErrorFormatter::format($error), $validationErrors),
            ]);
        }
        $maxComplexity = $this->intConfig('graphql.limits.max_query_complexity', 2500);
        try {
            [$complexityErrors, $complexity] = Complexity::calculate(
                $schema,
                $document,
                $variables,
                $operationName,
                ['maxQueryComplexity' => $maxComplexity],
            );
        } catch (Throwable) {
            return $this->rejectInvalidRequest($context, 'complexity_failed', 400, [
                'errors' => [[
                    'message' => 'Die Komplexität der Anfrage konnte nicht bestimmt werden.',
                    'extensions' => ['code' => 'GRAPHQL_VALIDATION_FAILED'],
                ]],
            ], 'error');
        }
        if ($complexityErrors !== []) {
            return $this->rejectInvalidRequest($context, 'query_complexity_exceeded', 400, [
                'errors' => array_map(static fn (Error $error): array => GraphqlErrorFormatter::format($error), $complexityErrors),
            ]);
        }
        $rate = $this->rateLimiter->consume($context->auth, $complexity);
        $rateHeaders = $this->rateHeaders($rate);
        if ($rate['limited']) {
            $this->audit->query($context->auth, 'blocked', 'rate_limited', 429);

            return new GraphqlProcessorResult(429, [
                'errors' => [GraphqlErrorFormatter::format(GraphqlError::rateLimited($rate['retryAfter']))],
            ], $rateHeaders + ['Retry-After' => (string) $rate['retryAfter']]);
        }
        $result = Executor::execute(
            $schema,
            $document,
            null,
            $context,
            $variables,
            $operationName,
            null,
            [
                'maxCoercionErrors' => $this->intConfig('graphql.limits.max_errors', 10),
                'maxLookAheadFields' => $this->intConfig('graphql.limits.max_look_ahead_fields', 20000),
            ],
        );
        $body = [];
        if ($result->errors !== []) {
            $body['errors'] = array_map(
                static fn (Error $error): array => GraphqlErrorFormatter::format($error),
                $result->errors,
            );
            foreach ($result->errors as $error) {
                $previous = $error->getPrevious();
                if ($previous !== null && ! $previous instanceof GraphqlError) {
                    Log::error('GraphQL-Abfrage intern fehlgeschlagen.', [
                        'exception_class' => $previous::class,
                    ]);
                }
            }
        }
        if ($result->data !== null) {
            $body['data'] = $result->data;
        }
        $body['extensions'] = ['complexity' => $complexity];
        $hasInternalError = isset($body['errors']) && is_array($body['errors']) && array_filter(
            $body['errors'],
            static fn (mixed $error): bool => is_array($error)
                && is_array($error['extensions'] ?? null)
                && ($error['extensions']['code'] ?? null) === GraphqlError::CODE_INTERNAL_ERROR,
        ) !== [];
        if ($hasInternalError) {
            $this->audit->query($context->auth, 'error', 'internal_error', 200);

            return new GraphqlProcessorResult(200, $body, $rateHeaders, $complexity);
        }
        if ($result->errors !== []) {
            $this->audit->query($context->auth, 'failure', 'execution_error', 200);

            return new GraphqlProcessorResult(200, $body, $rateHeaders, $complexity);
        }
        $this->audit->query($context->auth, 'success', null, 200);

        return new GraphqlProcessorResult(200, $body, $rateHeaders, $complexity);
    }

    /**
     * Begrenzt ungültige GraphQL-Abfragen und schreibt nach Überschreitung keine weiteren Auditwarnungen.
     *
     * @param  array<string, mixed>  $body  GraphQL-Fehlerantwort.
     * @return GraphqlProcessorResult Fehler- oder Ratenlimit-Antwort.
     */
    private function rejectInvalidRequest(
        GraphqlRequestContext $context,
        string $reason,
        int $status,
        array $body,
        string $auditOutcome = 'blocked',
    ): GraphqlProcessorResult {
        $subject = $context->clientIp.'|'.$context->auth->bindingHash();
        $rate = $this->rateLimiter->consumeInvalidAttempt('invalid_request', $subject);
        if ($rate['limited']) {
            return new GraphqlProcessorResult(429, [
                'errors' => [GraphqlErrorFormatter::format(GraphqlError::rateLimited($rate['retryAfter']))],
            ], $this->rateHeaders($rate) + ['Retry-After' => (string) $rate['retryAfter']]);
        }
        $this->audit->query($context->auth, $auditOutcome, $reason, $status);

        return new GraphqlProcessorResult($status, $body);
    }

    /**
     * Erstellt die Validierungsregeln inklusive Sicherheits- und Mengenlimits.
     *
     * @return list<ValidationRule>
     */
    private function validationRules(): array
    {
        $rules = array_values(DocumentValidator::defaultRules());
        $rules[] = new QueryDepth($this->intConfig('graphql.limits.max_query_depth', 8));
        if (config('graphql.introspection.enabled', false) !== true) {
            $rules[] = new DisableIntrospection(DisableIntrospection::ENABLED);
        }
        $rules[] = new GraphqlLimitRule(
            $this->intConfig('graphql.limits.max_aliases', 40),
            $this->intConfig('graphql.limits.max_operations', 3),
        );

        return $rules;
    }

    /**
     * Erzeugt die Rate-Limit-Header.
     *
     * @param  array{limited: bool, limit: int, remaining: int, retryAfter: int, reset: int}  $rate  Ergebnis der Ratenbegrenzung.
     * @return array<string, string>
     */
    private function rateHeaders(array $rate): array
    {
        return [
            'X-RateLimit-Limit' => (string) $rate['limit'],
            'X-RateLimit-Remaining' => (string) $rate['remaining'],
            'X-RateLimit-Reset' => (string) $rate['reset'],
        ];
    }

    /**
     * Liest einen positiven Integerwert aus der Konfiguration.
     */
    private function intConfig(string $key, int $fallback): int
    {
        $value = config($key, $fallback);

        return is_numeric($value) ? max(1, (int) $value) : $fallback;
    }
}
