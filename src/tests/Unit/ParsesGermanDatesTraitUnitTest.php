<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

namespace Tests\Unit;

use App\Traits\ParsesGermanDatesTrait;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

/** Prüft die gemeinsame Datumsnormalisierung der Kasualien-Aktionen. */
class ParsesGermanDatesTraitUnitTest extends TestCase
{
    /** Prüft deutsche Datumsformate, leere Werte und bereits geparste Carbon-Werte. */
    public function test_parses_german_dates(): void
    {
        $subject = $this->subject();
        $existing = Carbon::create(2024, 3, 4);

        $parsed = $subject->date('01.02.2024');
        $this->assertNotNull($parsed);
        $this->assertSame('2024-02-01', $parsed->format('Y-m-d'));
        $this->assertSame($existing, $subject->date($existing));
        $this->assertNull($subject->date(null));
        $this->assertNull($subject->date(''));
        $this->assertNull($subject->date('0'));
        $this->assertNull($subject->date(0));
    }

    /** Prüft die Umrechnung deutscher DateTime-Werte von Europe/Berlin nach UTC. */
    public function test_parses_german_date_times_in_utc(): void
    {
        $subject = $this->subject();
        $existing = Carbon::create(2024, 3, 4, 12, 0, 0, 'UTC');

        $parsed = $subject->dateTime('01.02.2024 14:30');
        $this->assertNotNull($parsed);
        $this->assertSame('2024-02-01 13:30', $parsed->format('Y-m-d H:i'));
        $this->assertSame('UTC', $parsed->getTimezone()->getName());
        $this->assertSame($existing, $subject->dateTime($existing));
        $this->assertNull($subject->dateTime(null));
        $this->assertNull($subject->dateTime('0'));
    }

    /**
     * Erzeugt eine Testklasse, die die geschützten Methoden des Traits nach außen bereitstellt.
     *
     * @return GermanDateParsingTestSubject Testobjekt mit den beiden öffentlichen Wrappern.
     */
    private function subject(): GermanDateParsingTestSubject
    {
        return new GermanDateParsingTestSubject;
    }
}

/**
 * Stellt die geschützten Parser des Traits als öffentliche Methoden für die Tests bereit.
 */
final class GermanDateParsingTestSubject
{
    use ParsesGermanDatesTrait;

    /**
     * Gibt das Ergebnis der gemeinsamen Datumsnormalisierung zurück.
     *
     * @param  mixed  $value  Rohe Datumseingabe.
     * @return Carbon|null Normalisiertes Datum oder null bei leerem Wert.
     */
    public function date($value): ?Carbon
    {
        return $this->parseDate($value);
    }

    /**
     * Gibt das Ergebnis der gemeinsamen DateTime-Normalisierung zurück.
     *
     * @param  mixed  $value  Rohe DateTime-Eingabe.
     * @return Carbon|null Normalisierter UTC-Zeitpunkt oder null bei leerem Wert.
     */
    public function dateTime($value): ?Carbon
    {
        return $this->parseDateTime($value);
    }
}
