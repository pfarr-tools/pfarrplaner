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

use App\Support\LoggingSafeLineFormatter;
use DateTimeImmutable;
use Monolog\Level;
use Monolog\LogRecord;
use Tests\TestCase;

/** Prüft, dass der zentrale Formatter keine gefälschten Logzeilen zulässt. */
final class LoggingSafeLineFormatterUnitTest extends TestCase
{
    /** Nachricht und Kontext bleiben in einer einzigen Protokollzeile. */
    public function test_formatter_escapes_line_breaks_in_message_and_context(): void
    {
        $record = new LogRecord(
            new DateTimeImmutable('2026-12-02T12:00:00+00:00'),
            'security',
            Level::Warning,
            "Anmeldung fehlgeschlagen\n[2026-12-02] INFO gefälscht",
            [
                'user_agent' => "Mozilla/5.0\r\n[2026-12-02] INFO gefälscht",
                'referer' => "https://example.test/a\u{2028}b",
            ],
        );

        $formatted = (new LoggingSafeLineFormatter)->format($record);

        self::assertSame(1, substr_count($formatted, "\n"));
        self::assertStringEndsWith("\n", $formatted);
        self::assertStringContainsString('Anmeldung fehlgeschlagen\\n', $formatted);
        self::assertStringContainsString('Mozilla/5.0\\r\\n', $formatted);
        self::assertStringContainsString('\\u2028', $formatted);
        self::assertStringNotContainsString("INFO gefälscht\n", $formatted);
    }
}
