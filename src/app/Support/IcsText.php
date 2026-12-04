<?php

namespace App\Support;

/**
 * Encodes untrusted text for RFC 5545 iCalendar properties.
 */
class IcsText
{
    /**
     * Escape a value for an iCalendar TEXT property.
     *
     * @param  mixed  $value  Candidate text value.
     * @return string RFC 5545 escaped text.
     */
    public static function escapeText(mixed $value): string
    {
        $text = is_scalar($value) || $value === null ? (string) $value : '';
        $text = str_replace('\\', '\\\\', $text);
        $text = preg_replace('/\r\n|\r|\n/', '\\n', $text) ?? '';

        return str_replace([',', ';'], ['\\,', '\\;'], $text);
    }

    /**
     * Create a safe HTML alternative description for an iCalendar property.
     *
     * @param  mixed  $teaser  Plain-text event teaser.
     * @param  mixed  $description  Plain-text event description.
     * @return string Safe HTML encoded as an iCalendar TEXT property.
     */
    public static function escapeHtmlDescription(mixed $teaser, mixed $description): string
    {
        $safeTeaser = htmlspecialchars(strip_tags(self::plainText($teaser)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeDescription = htmlspecialchars(
            strip_tags(self::plainText($description)),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        return self::escapeText(
            '<!DOCTYPE HTML><HTML lang="de"><BODY>'.$safeTeaser.'<HR />'.$safeDescription.'</BODY></HTML>'
        );
    }

    /**
     * Convert scalar values to text and discard unsupported types.
     *
     * @param  mixed  $value  Candidate text.
     * @return string Plain text.
     */
    private static function plainText(mixed $value): string
    {
        return is_scalar($value) || $value === null ? (string) $value : '';
    }
}
