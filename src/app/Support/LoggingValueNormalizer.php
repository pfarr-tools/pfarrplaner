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

namespace App\Support;

use DateTimeInterface;
use Stringable;
use Throwable;

/**
 * Normalisiert Werte, bevor sie in zeilenbasierte Protokolle geschrieben werden.
 *
 * Zeilentrenner und weitere Steuerzeichen werden in sichtbare Escape-Sequenzen
 * überführt, damit aus Anfragewerten oder Ausnahmetexten keine zusätzlichen
 * Protokollzeilen erzeugt werden können. Die Normalisierung ist deterministisch
 * und unabhängig von der Konfiguration des jeweiligen Log-Kanals.
 */
final class LoggingValueNormalizer
{
    /** Maximale Länge eines einzelnen Textwerts im Protokoll. */
    public const MAX_STRING_LENGTH = 512;

    /**
     * Ersetzungen für Zeilentrenner und Steuerzeichen.
     *
     * @var array<string, string>
     */
    private const LINE_BREAKS = [
        "\r\n" => '\\r\\n',
        "\n" => '\\n',
        "\r" => '\\r',
        "\u{0000}" => '\\u0000',
        "\u{0008}" => '\\u0008',
        "\u{000B}" => '\\u000B',
        "\u{000C}" => '\\u000C',
        "\u{0085}" => '\\u0085',
        "\u{2028}" => '\\u2028',
        "\u{2029}" => '\\u2029',
    ];

    /**
     * Normalisiert einen beliebigen Wert rekursiv für die Protokollierung.
     *
     * @param  mixed  $value  Zu protokollierender Wert aus Anfrage, Ausnahme oder Kontext
     * @return mixed Normalisierter Wert ohne echte Zeilentrenner in Textwerten
     */
    public static function normalize(mixed $value): mixed
    {
        if (is_string($value)) {
            return self::normalizeString($value);
        }

        if (is_array($value)) {
            $normalized = [];
            foreach ($value as $key => $item) {
                $normalized[$key] = self::normalize($item);
            }

            return $normalized;
        }

        if ($value instanceof DateTimeInterface) {
            return self::normalizeString($value->format(DATE_ATOM));
        }

        if ($value instanceof Throwable) {
            return [
                'class' => $value::class,
                'message' => self::normalizeString($value->getMessage()),
            ];
        }

        if ($value instanceof Stringable) {
            return self::normalizeString((string) $value);
        }

        if (is_object($value)) {
            return $value::class;
        }

        if (is_resource($value)) {
            return '[resource]';
        }

        return $value;
    }

    /**
     * Ersetzt Zeilen- und Steuerzeichen eines Textwerts durch Escape-Sequenzen.
     *
     * @param  string  $value  Rohwert aus Anfrage, Ausnahme oder Log-Kontext
     * @return string Sicher in einer einzelnen Protokollzeile darstellbarer Text
     */
    public static function normalizeString(string $value): string
    {
        $normalized = strtr($value, self::LINE_BREAKS);

        foreach (range(0, 31) as $code) {
            $character = chr($code);
            if ($character === "\t" || array_key_exists($character, self::LINE_BREAKS)) {
                continue;
            }
            $normalized = str_replace($character, sprintf('\\u%04X', $code), $normalized);
        }

        if (mb_strlen($normalized) > self::MAX_STRING_LENGTH) {
            return mb_substr($normalized, 0, self::MAX_STRING_LENGTH - 1).'…';
        }

        return $normalized;
    }
}
