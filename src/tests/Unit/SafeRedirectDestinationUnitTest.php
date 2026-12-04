<?php

namespace Tests\Unit;

use App\Support\SafeRedirectDestination;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests same-origin redirect destination validation.
 */
class SafeRedirectDestinationUnitTest extends TestCase
{
    /**
     * Ensure local relative paths resolve against the application origin.
     */
    public function test_local_path_is_resolved_against_application_url(): void
    {
        self::assertSame(
            'https://planner.example.test/absences?month=1',
            SafeRedirectDestination::normalize('/absences?month=1', 'https://planner.example.test')
        );
    }

    /**
     * Ensure external redirect allowlists reject unsafe schemes and hosts.
     *
     * @param  string  $url  Candidate external URL.
     * @param  bool  $expected  Whether the URL should be allowed.
     */
    #[DataProvider('externalRedirectUrls')]
    public function test_external_urls_must_use_an_allowed_https_host(string $url, bool $expected): void
    {
        self::assertSame(
            $expected,
            SafeRedirectDestination::usesAllowedHttpsHost($url, ['youtube.com', 'www.youtube.com', 'youtu.be'])
        );
    }

    /**
     * Provide external redirect URLs for allowlist testing.
     *
     * @return array<string, array{string, bool}>
     */
    public static function externalRedirectUrls(): array
    {
        return [
            'allowed video' => ['https://youtu.be/example', true],
            'allowed www host' => ['https://www.youtube.com/watch?v=example', true],
            'javascript scheme' => ['javascript:alert(1)', false],
            'http scheme' => ['http://youtube.com/watch?v=example', false],
            'lookalike host' => ['https://youtube.com.attacker.example/watch', false],
            'nonstandard port' => ['https://youtube.com:8443/watch', false],
            'credentialed host' => ['https://youtube.com@attacker.example/watch', false],
        ];
    }

    /**
     * Ensure absolute URLs are accepted only when they use the configured origin.
     *
     * @param  string  $destination  Candidate redirect URL.
     * @param  string|null  $expected  Expected normalized URL.
     */
    #[DataProvider('redirectDestinations')]
    public function test_only_same_origin_redirect_urls_are_accepted(string $destination, ?string $expected): void
    {
        self::assertSame(
            $expected,
            SafeRedirectDestination::normalize($destination, 'https://planner.example.test')
        );
    }

    /**
     * Provide safe and unsafe redirect destinations.
     *
     * @return array<string, array{string, string|null}>
     */
    public static function redirectDestinations(): array
    {
        return [
            'same origin' => ['https://planner.example.test/calendar', 'https://planner.example.test/calendar'],
            'external host' => ['https://attacker.example/calendar', null],
            'protocol relative' => ['//attacker.example/calendar', null],
            'javascript scheme' => ['javascript:alert(1)', null],
            'backslash host confusion' => ['\\\\attacker.example/calendar', null],
            'embedded credentials' => ['https://planner.example.test@attacker.example/', null],
        ];
    }
}
