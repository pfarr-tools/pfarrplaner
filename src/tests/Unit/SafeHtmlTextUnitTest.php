<?php

namespace Tests\Unit;

use App\Support\SafeHtmlText;
use PHPUnit\Framework\TestCase;

/**
 * Tests escaping of plain text rendered as HTML with line breaks.
 */
class SafeHtmlTextUnitTest extends TestCase
{
    /**
     * Ensure markup is escaped and only line break elements are emitted as HTML.
     */
    public function test_plain_text_is_escaped_before_line_breaks_are_added(): void
    {
        $html = SafeHtmlText::withLineBreaks("<img src=x onerror=alert(1)> & text\nsecond line")->toHtml();

        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt; &amp; text<br />', $html);
        self::assertStringNotContainsString('<img', $html);
    }
}
