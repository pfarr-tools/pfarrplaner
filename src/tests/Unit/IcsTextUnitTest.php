<?php

namespace Tests\Unit;

use App\Support\IcsText;
use App\Support\IcsValidator;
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

    /**
     * Ein UTC-Export mit gefalteter Content-Line besteht die ICS-Validierung.
     */
    public function test_validator_accepts_generated_utc_calendar(): void
    {
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Pfarrplaner//DE\r\nBEGIN:VEVENT\r\n"
            ."UID:42@example.test\r\nDTSTAMP:20261201T120000Z\r\n"
            ."DTSTART:20261206T170000Z\r\nDTEND:20261206T180000Z\r\n"
            ."SUMMARY:Erntedankgottesdienst\r\nDESCRIPTION:Ein langer Text, der gefaltet wird und weitergeht\r\n"
            ."END:VEVENT\r\nEND:VCALENDAR\r\n";

        self::assertSame([], (new IcsValidator)->validate($ics));
    }

    /**
     * TZID mit VTIMEZONE sowie RRULE und EXDATE werden als gültig erkannt.
     */
    public function test_validator_accepts_timezone_and_recurrence_fixture(): void
    {
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Pfarrplaner//DE\r\n"
            ."BEGIN:VTIMEZONE\r\nTZID:Europe/Berlin\r\nBEGIN:STANDARD\r\n"
            ."DTSTART:19701025T030000\r\nTZOFFSETFROM:+0200\r\nTZOFFSETTO:+0100\r\nEND:STANDARD\r\nEND:VTIMEZONE\r\n"
            ."BEGIN:VEVENT\r\nUID:43@example.test\r\nDTSTAMP:20261201T120000Z\r\n"
            ."DTSTART;TZID=Europe/Berlin:20261206T180000\r\nDTEND;TZID=Europe/Berlin:20261206T190000\r\n"
            ."RRULE:FREQ=WEEKLY;BYDAY=SU;UNTIL=20261231T230000Z\r\n"
            ."EXDATE;TZID=Europe/Berlin:20261213T180000\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

        self::assertSame([], (new IcsValidator)->validate($ics));
    }

    /**
     * Zeitangaben ohne Z und ohne TZID werden als uneindeutig gemeldet.
     */
    public function test_validator_rejects_floating_times(): void
    {
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Pfarrplaner//DE\r\nBEGIN:VEVENT\r\n"
            ."UID:44@example.test\r\nDTSTAMP:20261201T120000Z\r\n"
            ."DTSTART:20261206T180000\r\nDTEND:20261206T190000\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

        $errors = (new IcsValidator)->validate($ics);

        self::assertNotEmpty($errors);
        self::assertStringContainsString('DTSTART benötigt eine UTC-Zeitangabe mit Z oder TZID mit VTIMEZONE', implode("\n", $errors));
    }

    /**
     * Eine TZID ohne zugehörige VTIMEZONE wird gemeldet.
     */
    public function test_validator_rejects_timezone_without_vtimezone(): void
    {
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Pfarrplaner//DE\r\nBEGIN:VEVENT\r\n"
            ."UID:45@example.test\r\nDTSTAMP:20261201T120000Z\r\n"
            ."DTSTART;TZID=Europe/Berlin:20261206T180000\r\nDTEND;TZID=Europe/Berlin:20261206T190000\r\n"
            ."END:VEVENT\r\nEND:VCALENDAR\r\n";

        $errors = (new IcsValidator)->validate($ics);

        self::assertContains('Zeile 7: TZID Europe/Berlin hat keine zugehörige VTIMEZONE', $errors);
    }

    /**
     * Ungültige RRULE- und EXDATE-Werte werden mit Zeilennummer gemeldet.
     */
    public function test_validator_rejects_invalid_recurrence_and_exception_dates(): void
    {
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Pfarrplaner//DE\r\nBEGIN:VEVENT\r\n"
            ."UID:46@example.test\r\nDTSTAMP:20261201T120000Z\r\n"
            ."DTSTART:20261206T170000Z\r\nDTEND:20261206T180000Z\r\n"
            ."RRULE:FREQ=WEEKLY;BYDAY=XX;COUNT=0;UNTIL=20261301T000000Z\r\n"
            ."EXDATE:20261213T250000Z\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

        $errors = implode("\n", (new IcsValidator)->validate($ics));

        self::assertStringContainsString('Ungültiger RRULE-BYDAY-Wert XX', $errors);
        self::assertStringContainsString('RRULE-Wert COUNT=0 liegt außerhalb des Wertebereichs', $errors);
        self::assertStringContainsString('RRULE-UNTIL muss eine UTC-Zeitangabe mit Z oder ein Datum sein', $errors);
        self::assertStringContainsString('EXDATE enthält eine ungültige UTC-Zeit', $errors);
    }
}
