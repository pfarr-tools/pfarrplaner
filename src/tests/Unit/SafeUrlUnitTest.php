<?php

namespace Tests\Unit;

use App\Support\SafeUrl;
use Closure;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Translation\PotentiallyTranslatedString;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Tests the central URL scheme validation for link targets.
 */
class SafeUrlUnitTest extends TestCase
{
    /**
     * Ensure ordinary absolute http(s) URLs are accepted.
     *
     * @param  string  $url  Candidate link target.
     */
    #[DataProvider('allowedUrls')]
    public function test_allowed_urls_are_accepted(string $url): void
    {
        self::assertTrue(SafeUrl::isAllowed($url));
        self::assertSame($url, SafeUrl::sanitize($url));
    }

    /**
     * Ensure executable schemes, protocol tricks and malformed URLs are rejected.
     *
     * @param  string|null  $url  Candidate link target.
     */
    #[DataProvider('blockedUrls')]
    public function test_unsafe_urls_are_rejected(?string $url): void
    {
        self::assertFalse(SafeUrl::isAllowed($url));
        self::assertNull(SafeUrl::sanitize($url));
    }

    /**
     * Ensure schemes that are only needed in rich text stay opt-in.
     */
    public function test_additional_schemes_can_be_allowed_explicitly(): void
    {
        self::assertTrue(SafeUrl::isAllowed('mailto:info@example.org', ['http', 'https', 'mailto', 'tel']));
        self::assertTrue(SafeUrl::isAllowed('tel:+49743312345', ['http', 'https', 'mailto', 'tel']));
        self::assertFalse(SafeUrl::isAllowed('mailto:info@example.org'));
        self::assertFalse(SafeUrl::isAllowed('tel:+49743312345'));
    }

    /**
     * Ensure the validation rule rejects unsafe values and accepts safe ones.
     *
     * @param  string|null  $value  Submitted URL.
     * @param  bool  $expected  Whether the rule should pass.
     */
    #[DataProvider('ruleValues')]
    public function test_validation_rule(?string $value, bool $expected): void
    {
        self::assertSame($expected, $this->runRule($value));
    }

    /**
     * Run the validation rule and report whether it produced an error.
     *
     * @param  mixed  $value  Submitted URL.
     * @return bool True when no validation error was registered.
     */
    private function runRule(mixed $value): bool
    {
        $failed = false;
        /** @var Closure(string, ?string=): PotentiallyTranslatedString $fail */
        $fail = function (string $message) use (&$failed): PotentiallyTranslatedString {
            $failed = true;
            /** @var Translator $translator */
            $translator = app('translator');

            return new PotentiallyTranslatedString($message, $translator);
        };
        (new SafeUrl)->validate('external_url', $value, $fail);

        return ! $failed;
    }

    /**
     * Provide link targets that are safe to render.
     *
     * @return array<string, array{string}>
     */
    public static function allowedUrls(): array
    {
        return [
            'https' => ['https://example.org'],
            'http with path and query' => ['http://example.org/pfad?a=1&b=2#anker'],
            'mixed case scheme and host' => ['HTTPS://EXAMPLE.ORG/Pfad'],
            'nonstandard port' => ['https://example.org:8443/livestream'],
            'youtube short link' => ['https://youtu.be/abc123'],
        ];
    }

    /**
     * Provide link targets that must never reach an href attribute.
     *
     * @return array<string, array{string|null}>
     */
    public static function blockedUrls(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'mixed case javascript' => ['JaVaScRiPt:alert(1)'],
            'data' => ['data:text/html;base64,PHNjcmlwdD4='],
            'vbscript' => ['vbscript:msgbox(1)'],
            'file' => ['file:///etc/passwd'],
            'scheme relative' => ['//evil.example/path'],
            'single slash scheme trick' => ['http:/\\evil.example'],
            'backslash scheme trick' => ['https:\\evil.example'],
            'relative path' => ['/relativer/pfad'],
            'no scheme' => ['example.org'],
            'scheme with following scheme' => ['http:javascript:alert(1)'],
            'missing host' => ['https://'],
            'empty host' => ['https:///pfad'],
            'user info' => ['https://user@example.org'],
            'credentials' => ['https://user:pass@example.org'],
            'embedded line break' => ["https://example.org\r\nSet-Cookie: session=abc"],
            'embedded null byte' => ["https://example.org\0.evil.example"],
            'embedded backslash' => ['https://example.org\\@evil.example'],
            'empty string' => [''],
            'null' => [null],
        ];
    }

    /**
     * Provide submitted values for the validation rule.
     *
     * @return array<string, array{string|null, bool}>
     */
    public static function ruleValues(): array
    {
        return [
            'valid URL' => ['https://example.org', true],
            'empty value' => ['', true],
            'null value' => [null, true],
            'javascript URL' => ['javascript:alert(1)', false],
            'scheme relative URL' => ['//evil.example', false],
        ];
    }
}
