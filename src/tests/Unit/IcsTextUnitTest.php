<?php

namespace Tests\Unit;

use App\Support\IcsText;
use PHPUnit\Framework\TestCase;

/**
 * Tests escaping of text values in iCalendar properties.
 */
class IcsTextUnitTest extends TestCase
{
    /**
     * Ensure line breaks and iCalendar text delimiters cannot create new properties.
     */
    public function test_text_escapes_crlf_backslash_comma_and_semicolon(): void
    {
        $escaped = IcsText::escapeText("Hall\r\nATTENDEE:attacker@example.test, room; west\\corner");

        self::assertSame(
            'Hall\\nATTENDEE:attacker@example.test\\, room\\; west\\\\corner',
            $escaped
        );
        self::assertStringNotContainsString("\r", $escaped);
        self::assertStringNotContainsString("\n", $escaped);
    }

    /**
     * Ensure HTML alternative descriptions contain escaped text and no active markup.
     */
    public function test_html_description_escapes_untrusted_markup_and_calendar_delimiters(): void
    {
        $escaped = IcsText::escapeHtmlDescription(
            '<img src=x onerror=alert(1)> <b>News</b>',
            '<script>alert(2)</script> & more'
        );

        self::assertStringContainsString('News', $escaped);
        self::assertStringContainsString('&amp\\; more', $escaped);
        self::assertStringNotContainsString('<img', $escaped);
        self::assertStringNotContainsString('<script', $escaped);
        self::assertStringNotContainsString("\n", $escaped);
    }
}
