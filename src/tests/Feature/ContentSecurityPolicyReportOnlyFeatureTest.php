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

namespace Tests\Feature;

use Illuminate\Support\Facades\Log;
use Mockery\VerificationDirector;
use Tests\TestCase;

/**
 * Prüft die Report-Only-CSP und die datensparsame Annahme der Browserberichte.
 */
final class ContentSecurityPolicyReportOnlyFeatureTest extends TestCase
{
    /**
     * HTML-Antworten enthalten eine nicht erzwingende Policy ohne unsichere Skript-Ausnahme.
     */
    public function test_html_response_has_report_only_policy_without_unsafe_inline_scripts(): void
    {
        config()->set('csp.enforce', false);

        $response = $this->get('/__test/500');

        $response->assertStatus(500);
        $policy = $response->headers->get('Content-Security-Policy-Report-Only');
        self::assertIsString($policy);
        self::assertStringContainsString("default-src 'self'", $policy);
        self::assertStringContainsString("script-src 'self'", $policy);
        self::assertStringContainsString("style-src-attr 'unsafe-inline'", $policy);
        self::assertStringContainsString('report-uri /csp-report', $policy);
        self::assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $policy);
        $clientPort = filter_var(config('broadcasting.connections.pusher.options.client_port'), FILTER_VALIDATE_INT);
        self::assertNotFalse($clientPort);
        self::assertStringContainsString(":{$clientPort}", $policy);
    }

    /**
     * CSP-Berichte protokollieren nur Direktive, Quellenursprung und Pfad-Hash.
     */
    public function test_report_endpoint_redacts_paths_and_query_parameters(): void
    {
        $logger = Log::spy();
        $report = json_encode([
            'csp-report' => [
                'effective-directive' => 'script-src',
                'blocked-uri' => 'https://evil.example/path?token=secret',
                'document-uri' => 'https://pfarrplaner.test/person/42?token=secret',
            ],
        ], JSON_THROW_ON_ERROR);

        $response = $this->call(
            'POST',
            '/csp-report',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/csp-report'],
            $report
        );

        self::assertSame(204, $response->getStatusCode());
        /** @var VerificationDirector $noticeVerification */
        $noticeVerification = $logger->shouldHaveReceived('notice');
        $noticeVerification->once()->withArgs(static function (string $message, array $context): bool {
            $encodedContext = serialize($context);

            return $message === 'CSP-Verstoß gemeldet'
                && $context['directive'] === 'script-src'
                && $context['blocked_origin'] === 'https://evil.example'
                && isset($context['document_path_hash'])
                && ! str_contains($encodedContext, 'secret')
                && ! str_contains($encodedContext, '/person/42');
        });
    }

    /**
     * Übergroße Reports werden ohne Verarbeitung abgewiesen.
     */
    public function test_report_endpoint_rejects_oversized_payloads(): void
    {
        $response = $this->call(
            'POST',
            '/csp-report',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/csp-report'],
            str_repeat('x', 8193)
        );

        self::assertSame(413, $response->getStatusCode());
    }
}
