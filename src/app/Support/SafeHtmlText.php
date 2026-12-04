<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Creates safe HTML fragments from plain text values.
 */
class SafeHtmlText
{
    /**
     * Escape plain text and preserve line breaks as HTML breaks.
     *
     * @param  string|null  $text  Untrusted plain text.
     * @return HtmlString Escaped text with safe line break elements.
     */
    public static function withLineBreaks(?string $text): HtmlString
    {
        return new HtmlString(nl2br(self::escape($text)));
    }

    /**
     * Escape a plain-text value for HTML element content.
     *
     * @param  mixed  $text  Candidate plain-text value.
     * @return string HTML-escaped text.
     */
    public static function escape(mixed $text): string
    {
        $plainText = is_scalar($text) || $text === null ? (string) $text : '';

        return htmlspecialchars($plainText, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
