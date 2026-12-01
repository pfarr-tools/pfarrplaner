<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 */

namespace Tests\Unit;

use Illuminate\Support\Js;
use PHPUnit\Framework\TestCase;

/**
 * Tests JavaScript-safe serialization used in Blade inline scripts.
 */
class JavaScriptSerializationUnitTest extends TestCase
{
    /**
     * Ensure dynamically serialized strings cannot terminate an inline script element.
     */
    public function test_inline_script_serialization_escapes_html_script_delimiters(): void
    {
        $serialized = Js::from('</script><script>alert("injected")</script>')->toHtml();

        self::assertStringNotContainsString('</script>', $serialized);
        self::assertStringContainsString('\\u003C', $serialized);
    }
}
