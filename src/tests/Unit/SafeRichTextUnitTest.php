<?php

namespace Tests\Unit;

use App\Support\SafeRichText;
use PHPUnit\Framework\TestCase;

/**
 * Tests sanitization of rich-text content before public HTML rendering.
 */
class SafeRichTextUnitTest extends TestCase
{
    /**
     * Ensure safe formatting remains while scripts, attributes, and active elements are removed.
     */
    public function test_rich_text_keeps_safe_formatting_and_removes_active_markup(): void
    {
        $html = SafeRichText::sanitize(
            '<p onclick="alert(1)">Safe <strong>text</strong><script>alert(2)</script>'
            .'<img src="x" onerror="alert(3)"><a href="javascript:alert(4)">unsafe link</a>'
            .'<a href="https://pfarrplaner.de/info" target="_blank">safe link</a></p>'
            .'<a href="/gemeinde/info">relative link</a><svg><script>alert(5)</script></svg>'
        )->toHtml();

        self::assertStringContainsString('<p>Safe <strong>text</strong><a>unsafe link</a><a href="https://pfarrplaner.de/info">safe link</a></p>', $html);
        self::assertStringContainsString('<a href="/gemeinde/info">relative link</a>', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('<svg', $html);
        self::assertStringNotContainsString('onclick', $html);
        self::assertStringNotContainsString('onerror', $html);
        self::assertStringNotContainsString('javascript:', $html);
    }

    /**
     * Ensure oversized and invalid UTF-8 input is handled safely by the sanitizer.
     */
    public function test_rich_text_handles_oversized_and_invalid_utf8_input(): void
    {
        self::assertStringNotContainsString('<script', SafeRichText::sanitize(str_repeat('a', 20_001).'<script>x</script>')->toHtml());
        self::assertSame('', SafeRichText::sanitize("\xB1\x31")->toHtml());
    }
}
