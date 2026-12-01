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
        return new HtmlString(nl2br(e($text ?? '')));
    }
}
