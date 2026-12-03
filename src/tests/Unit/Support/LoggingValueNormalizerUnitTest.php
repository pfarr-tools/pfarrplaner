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

namespace Tests\Unit\Support;

use App\Support\LoggingValueNormalizer;
use RuntimeException;
use Tests\TestCase;

/** Prüft die zentrale Normalisierung aller geloggten Werte. */
final class LoggingValueNormalizerUnitTest extends TestCase
{
    /** CR, LF und CRLF werden in sichtbare Escape-Sequenzen überführt. */
    public function test_escapes_carriage_return_and_line_feed(): void
    {
        self::assertSame(
            'erste\r\nzweite\ndritte\rvierte',
            LoggingValueNormalizer::normalizeString("erste\r\nzweite\ndritte\rvierte"),
        );
    }

    /** Unicode-Zeilentrenner und weitere Steuerzeichen werden ebenfalls escaped. */
    public function test_escapes_unicode_line_separators_and_control_characters(): void
    {
        self::assertSame(
            'a\u2028b\u2029c\u0085d\u000Be\u000Cf\u0000g'."\t".'h',
            LoggingValueNormalizer::normalizeString("a\u{2028}b\u{2029}c\u{0085}d\u{000B}e\u{000C}f\0g\th"),
        );
    }

    /** Gewöhnlicher Text bleibt unverändert, lange Werte werden begrenzt. */
    public function test_keeps_plain_text_and_limits_length(): void
    {
        self::assertSame('Gute Nachricht 123', LoggingValueNormalizer::normalizeString('Gute Nachricht 123'));

        $long = str_repeat('a', LoggingValueNormalizer::MAX_STRING_LENGTH + 100);
        $normalized = LoggingValueNormalizer::normalizeString($long);

        self::assertSame(LoggingValueNormalizer::MAX_STRING_LENGTH, mb_strlen($normalized));
        self::assertStringEndsWith('…', $normalized);
    }

    /** Arrays und Ausnahmen werden rekursiv normalisiert. */
    public function test_normalizes_nested_values_and_exception_messages(): void
    {
        $normalized = LoggingValueNormalizer::normalize([
            'user_agent' => "Mozilla/5.0\n[2026-12-02] INFO gefälscht",
            'error' => new RuntimeException("Boom\r\n[2026-12-02] INFO gefälscht"),
            'object' => new NormalizerTestObject,
        ]);

        self::assertIsArray($normalized);
        self::assertSame('Mozilla/5.0\\n[2026-12-02] INFO gefälscht', $normalized['user_agent']);
        self::assertSame([
            'class' => RuntimeException::class,
            'message' => 'Boom\\r\\n[2026-12-02] INFO gefälscht',
        ], $normalized['error']);
        self::assertSame(NormalizerTestObject::class, $normalized['object']);
    }
}

/**
 * Einfaches Testobjekt ohne Stringable- oder Throwable-Schnittstelle.
 */
final class NormalizerTestObject {}
