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

/**
 * Pragmatische Validierung der von Pfarrplaner erzeugten iCalendar-Dateien.
 *
 * Der Prüfer deckt Struktur, UTC-Zeitangaben beziehungsweise TZID mit
 * VTIMEZONE, Wiederholungsregeln und Ausnahmedaten ab. Er ist keine vollständige
 * RFC-5545-Zertifizierung: nicht geprüft werden unter anderem
 * Umschaltungsregeln für Alarm-Daten, Anhang-Parameter und
 * die semantische Abfolge mehrerer Wiederholungsregeln.
 */
class IcsValidator
{
    /** @var array<string, true> Erlaubte Komponentennamen nach RFC 5545. */
    private const COMPONENTS = [
        'VCALENDAR' => true,
        'VEVENT' => true,
        'VTODO' => true,
        'VJOURNAL' => true,
        'VFREEBUSY' => true,
        'VTIMEZONE' => true,
        'STANDARD' => true,
        'DAYLIGHT' => true,
        'VALARM' => true,
    ];

    /** @var array<string, true> Erlaubte FREQ-Werte einer RRULE. */
    private const FREQUENCIES = [
        'SECONDLY' => true,
        'MINUTELY' => true,
        'HOURLY' => true,
        'DAILY' => true,
        'WEEKLY' => true,
        'MONTHLY' => true,
        'YEARLY' => true,
    ];

    /** @var array<string, array{min: int, max: int}> Wertebereiche numerischer RRULE-Teile. */
    private const NUMERIC_RULE_PARTS = [
        'BYSECOND' => ['min' => 0, 'max' => 59],
        'BYMINUTE' => ['min' => 0, 'max' => 59],
        'BYHOUR' => ['min' => 0, 'max' => 23],
        'BYMONTHDAY' => ['min' => -31, 'max' => 31],
        'BYYEARDAY' => ['min' => -366, 'max' => 366],
        'BYWEEKNO' => ['min' => -53, 'max' => 53],
        'BYMONTH' => ['min' => 1, 'max' => 12],
        'BYSETPOS' => ['min' => -366, 'max' => 366],
        'COUNT' => ['min' => 1, 'max' => PHP_INT_MAX],
        'INTERVAL' => ['min' => 1, 'max' => PHP_INT_MAX],
    ];

    /** @var array<string, true> Erlaubte Wochentagskürzel. */
    private const WEEKDAYS = [
        'MO' => true,
        'TU' => true,
        'WE' => true,
        'TH' => true,
        'FR' => true,
        'SA' => true,
        'SU' => true,
    ];

    /**
     * Validiert eine iCalendar-Datei und liefert eine Liste lesbarer Befunde.
     *
     * @param  string  $ics  Rohtext der iCalendar-Datei.
     * @return list<string> Befunde; eine leere Liste bedeutet „gültig“.
     */
    public function validate(string $ics): array
    {
        $errors = [];
        $lines = $this->unfold($ics);
        $timeZones = $this->collectTimeZones($lines);

        $this->validateEnvelope($lines, $errors);
        $this->validateComponents($lines, $timeZones, $errors);

        return $errors;
    }

    /**
     * Hebt gefaltete Content-Lines auf und behält die ursprüngliche Zeilennummer.
     *
     * @param  string  $ics  Rohtext der iCalendar-Datei.
     * @return list<array{number: int, text: string}> Aufgelöste Content-Lines.
     */
    private function unfold(string $ics): array
    {
        $lines = [];
        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $ics)) as $index => $line) {
            if ($line === '') {
                continue;
            }
            if (($line[0] === ' ' || $line[0] === "\t") && $lines !== []) {
                $last = count($lines) - 1;
                $lines[$last]['text'] .= substr($line, 1);

                continue;
            }
            $lines[] = ['number' => $index + 1, 'text' => $line];
        }

        return $lines;
    }

    /**
     * Zerlegt eine Content-Line in Namen, Parameter und Wert.
     *
     * @param  string  $text  Eine bereits aufgelöste Content-Line.
     * @return array{name: string, params: array<string, string>, value: string}|null Zerlegte Line oder null bei Syntaxfehler.
     */
    private function parseLine(string $text): ?array
    {
        $colon = strpos($text, ':');
        if ($colon === false) {
            return null;
        }
        $segments = explode(';', substr($text, 0, $colon));
        $name = array_shift($segments);
        if ($name === null || preg_match('/^[A-Za-z0-9-]+$/', $name) !== 1) {
            return null;
        }

        $params = [];
        foreach ($segments as $segment) {
            $equals = strpos($segment, '=');
            if ($equals === false) {
                return null;
            }
            $params[strtoupper(substr($segment, 0, $equals))] = trim(substr($segment, $equals + 1), '"');
        }

        return [
            'name' => strtoupper($name),
            'params' => $params,
            'value' => substr($text, $colon + 1),
        ];
    }

    /**
     * Sammelt alle deklarierten TZID-Werte aus VTIMEZONE-Komponenten.
     *
     * @param  list<array{number: int, text: string}>  $lines  Aufgelöste Content-Lines.
     * @return array<string, true> Bekannte Zeitzonenbezeichner.
     */
    private function collectTimeZones(array $lines): array
    {
        $timeZones = [];
        foreach ($lines as $line) {
            $parsed = $this->parseLine($line['text']);
            if ($parsed !== null && $parsed['name'] === 'TZID' && $parsed['value'] !== '') {
                $timeZones[$parsed['value']] = true;
            }
        }

        return $timeZones;
    }

    /**
     * Prüft die äußere Hülle des Kalenders.
     *
     * @param  list<array{number: int, text: string}>  $lines  Aufgelöste Content-Lines.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     */
    private function validateEnvelope(array $lines, array &$errors): void
    {
        $names = [];
        foreach ($lines as $line) {
            $parsed = $this->parseLine($line['text']);
            if ($parsed !== null) {
                $names[$parsed['name']] = true;
            }
        }
        foreach (['BEGIN:VCALENDAR', 'END:VCALENDAR'] as $required) {
            if (! in_array($required, array_column($lines, 'text'), true)) {
                $errors[] = 'Pflichtzeile fehlt: '.$required;
            }
        }
        foreach (['VERSION', 'PRODID'] as $required) {
            if (! isset($names[$required])) {
                $errors[] = 'Pflichteigenschaft fehlt: '.$required;
            }
        }
        if (isset($names['VERSION'])) {
            foreach ($lines as $line) {
                $parsed = $this->parseLine($line['text']);
                if ($parsed !== null && $parsed['name'] === 'VERSION' && $parsed['value'] !== '2.0') {
                    $errors[] = 'Zeile '.$line['number'].': Unsupported VERSION '.$parsed['value'];
                }
            }
        }
    }

    /**
     * Prüft Komponenten, Zeitangaben und Wiederholungsregeln Zeile für Zeile.
     *
     * @param  list<array{number: int, text: string}>  $lines  Aufgelöste Content-Lines.
     * @param  array<string, true>  $timeZones  Bekannte Zeitzonenbezeichner.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     */
    private function validateComponents(array $lines, array $timeZones, array &$errors): void
    {
        /** @var list<string> $stack */
        $stack = [];
        /** @var list<array{uid: bool, dtstamp: bool, startValid: bool, endValid: bool, start: int|null, end: int|null}> $events */
        $events = [];
        /** @var array<string, bool> $timeZoneParts */
        $timeZoneParts = [];

        foreach ($lines as $line) {
            $parsed = $this->parseLine($line['text']);
            if ($parsed === null) {
                $errors[] = 'Zeile '.$line['number'].': Ungültige Content-Line';

                continue;
            }

            if ($parsed['name'] === 'BEGIN') {
                $component = strtoupper($parsed['value']);
                if (! isset(self::COMPONENTS[$component])) {
                    $errors[] = 'Zeile '.$line['number'].': Unbekannte Komponente '.$component;
                }
                $stack[] = $component;
                if ($component === 'VEVENT') {
                    $events[] = ['uid' => false, 'dtstamp' => false, 'startValid' => false, 'endValid' => false, 'start' => null, 'end' => null];
                }
                if ($component === 'VTIMEZONE') {
                    $timeZoneParts = [];
                }

                continue;
            }

            if ($parsed['name'] === 'END') {
                $component = strtoupper($parsed['value']);
                $open = array_pop($stack);
                if ($open !== $component) {
                    $errors[] = 'Zeile '.$line['number'].': END '.$component.' passt nicht zu '.($open ?? 'keiner offenen Komponente');
                }
                if ($component === 'VEVENT') {
                    $event = array_pop($events);
                    if (is_array($event)) {
                        $this->validateEvent($event, $line['number'], $errors);
                    }
                }
                if (($component === 'STANDARD' || $component === 'DAYLIGHT') && $stack !== [] && end($stack) === 'VTIMEZONE') {
                    $timeZoneParts[$component] = true;
                }
                if ($component === 'VTIMEZONE') {
                    if ($timeZoneParts === []) {
                        $errors[] = 'Zeile '.$line['number'].': VTIMEZONE ohne STANDARD- oder DAYLIGHT-Observanz';
                    }
                    $timeZoneParts = [];
                }

                continue;
            }

            $this->validateProperty($parsed, $line['number'], $stack, $timeZones, $events, $errors);
        }

        if ($stack !== []) {
            $errors[] = 'Nicht geschlossene Komponenten: '.implode(', ', array_reverse($stack));
        }
    }

    /**
     * Validiert eine einzelne Eigenschaft im Kontext ihrer Komponente.
     *
     * @param  array{name: string, params: array<string, string>, value: string}  $property  Zerlegte Eigenschaft.
     * @param  int  $lineNumber  Ursprüngliche Zeilennummer.
     * @param  list<string>  $stack  Aktuell offene Komponenten.
     * @param  array<string, true>  $timeZones  Bekannte Zeitzonenbezeichner.
     * @param  list<array{uid: bool, dtstamp: bool, startValid: bool, endValid: bool, start: int|null, end: int|null}>  $events  Offene VEVENT-Zustände.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     */
    private function validateProperty(
        array $property,
        int $lineNumber,
        array $stack,
        array $timeZones,
        array &$events,
        array &$errors
    ): void {
        $name = $property['name'];
        $eventIndex = count($events) - 1;

        if ($eventIndex >= 0) {
            if ($name === 'UID' && $property['value'] !== '') {
                $event = $events[$eventIndex];
                $event['uid'] = true;
                $events[$eventIndex] = $event;
            }
            if ($name === 'DTSTAMP') {
                $event = $events[$eventIndex];
                $event['dtstamp'] = $this->isUtcDateTime($property['value']);
                $events[$eventIndex] = $event;
                if (! $event['dtstamp']) {
                    $errors[] = 'Zeile '.$lineNumber.': DTSTAMP muss eine UTC-Zeitangabe mit Z sein';
                }
            }
            if ($name === 'DTSTART' || $name === 'DTEND') {
                $timestamp = $this->validateTemporal($name, $property, $timeZones, $lineNumber, $errors);
                $valid = $timestamp !== null
                    || isset($property['params']['TZID'])
                    || ($property['params']['VALUE'] ?? '') === 'DATE'
                    || preg_match('/^\d{8}$/', $property['value']) === 1;
                $event = $events[$eventIndex];
                if ($name === 'DTSTART') {
                    $event['startValid'] = $valid;
                    $event['start'] = $timestamp;
                } else {
                    $event['endValid'] = $valid;
                    $event['end'] = $timestamp;
                }
                $events[$eventIndex] = $event;
            }
            if ($name === 'RRULE') {
                $this->validateRRule($property, $lineNumber, $errors);
            }
            if ($name === 'EXDATE' || $name === 'RDATE') {
                $this->validateDateList($name, $property, $timeZones, $lineNumber, $errors);
            }
        }

        if ($name === 'TZID' && $stack !== [] && end($stack) === 'VTIMEZONE' && $property['value'] === '') {
            $errors[] = 'Zeile '.$lineNumber.': VTIMEZONE ohne TZID';
        }
    }

    /**
     * Prüft DTSTART/DTEND auf UTC, TZID mit VTIMEZONE oder ein Datumsformat.
     *
     * @param  string  $name  Eigenschaftsname für die Fehlermeldung.
     * @param  array{name: string, params: array<string, string>, value: string}  $property  Zerlegte Eigenschaft.
     * @param  array<string, true>  $timeZones  Bekannte Zeitzonenbezeichner.
     * @param  int  $lineNumber  Ursprüngliche Zeilennummer.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     * @return int|null Vergleichbarer UTC-Zeitstempel, sofern die Angabe eine besitzt.
     */
    private function validateTemporal(string $name, array $property, array $timeZones, int $lineNumber, array &$errors): ?int
    {
        $value = $property['value'];
        $params = $property['params'];
        $hasTimeZone = isset($params['TZID']) && $params['TZID'] !== '';
        $isDate = ($params['VALUE'] ?? '') === 'DATE' || preg_match('/^\d{8}$/', $value) === 1;

        if ($isDate) {
            if (preg_match('/^\d{8}$/', $value) !== 1 || ! $this->isValidDate($value)) {
                $errors[] = 'Zeile '.$lineNumber.': '.$name.' hat kein gültiges Datum';

                return null;
            }
            if ($hasTimeZone) {
                $errors[] = 'Zeile '.$lineNumber.': '.$name.' darf bei VALUE=DATE keinen TZID haben';
            }

            return $this->utcTimestamp($value.'T000000Z');
        }

        if (str_ends_with($value, 'Z')) {
            if (! $this->isUtcDateTime($value)) {
                $errors[] = 'Zeile '.$lineNumber.': '.$name.' hat keine gültige UTC-Zeitangabe';

                return null;
            }
            if ($hasTimeZone) {
                $errors[] = 'Zeile '.$lineNumber.': '.$name.' darf nicht zugleich Z und TZID verwenden';
            }

            return $this->utcTimestamp($value);
        }

        if (! $hasTimeZone) {
            $errors[] = 'Zeile '.$lineNumber.': '.$name.' benötigt eine UTC-Zeitangabe mit Z oder TZID mit VTIMEZONE';

            return null;
        }
        if (! isset($timeZones[$params['TZID']])) {
            $errors[] = 'Zeile '.$lineNumber.': TZID '.$params['TZID'].' hat keine zugehörige VTIMEZONE';
        }
        if (! $this->isLocalDateTime($value)) {
            $errors[] = 'Zeile '.$lineNumber.': '.$name.' hat keine gültige lokale Zeitangabe';
        }

        return null;
    }

    /**
     * Prüft das Datumsformat JJJJMMTT.
     *
     * @param  string  $value  Zu prüfender Wert.
     * @return bool Wahr, wenn das Datum im Kalender existiert.
     */
    private function isValidDate(string $value): bool
    {
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $matches) !== 1) {
            return false;
        }

        return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]);
    }

    /**
     * Prüft eine UTC-Zeitangabe der Form JJJJMMTTThhmmssZ.
     *
     * @param  string  $value  Zu prüfender Wert.
     * @return bool Wahr, wenn die Angabe gültig ist.
     */
    private function isUtcDateTime(string $value): bool
    {
        return preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})Z$/', $value, $matches) === 1
            && checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])
            && (int) $matches[4] < 24
            && (int) $matches[5] < 60
            && (int) $matches[6] < 60;
    }

    /**
     * Prüft eine lokale Zeitangabe der Form JJJJMMTTThhmmss.
     *
     * @param  string  $value  Zu prüfender Wert.
     * @return bool Wahr, wenn die Angabe gültig ist.
     */
    private function isLocalDateTime(string $value): bool
    {
        return preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})$/', $value, $matches) === 1
            && checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])
            && (int) $matches[4] < 24
            && (int) $matches[5] < 60
            && (int) $matches[6] < 60;
    }

    /**
     * Wandelt eine geprüfte UTC-Zeitangabe in einen vergleichbaren Zeitstempel um.
     *
     * @param  string  $value  UTC-Zeitangabe der Form JJJJMMTTThhmmssZ.
     * @return int|null Zeitstempel oder null bei ungültiger Eingabe.
     */
    private function utcTimestamp(string $value): ?int
    {
        $timestamp = strtotime($value);

        return is_int($timestamp) ? $timestamp : null;
    }

    /**
     * Prüft die Pflichteigenschaften eines abgeschlossenen VEVENT.
     *
     * @param  array{uid: bool, dtstamp: bool, startValid: bool, endValid: bool, start: int|null, end: int|null}  $event  Gesammelter Zustand des VEVENT.
     * @param  int  $lineNumber  Zeilennummer des END:VEVENT.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     */
    private function validateEvent(array $event, int $lineNumber, array &$errors): void
    {
        if (! $event['uid']) {
            $errors[] = 'Zeile '.$lineNumber.': VEVENT ohne UID';
        }
        if (! $event['dtstamp']) {
            $errors[] = 'Zeile '.$lineNumber.': VEVENT ohne gültiges DTSTAMP';
        }
        if (! $event['startValid']) {
            $errors[] = 'Zeile '.$lineNumber.': VEVENT ohne gültiges DTSTART';
        }
        if (! $event['endValid']) {
            $errors[] = 'Zeile '.$lineNumber.': VEVENT ohne gültiges DTEND';

            return;
        }
        if ($event['start'] !== null && $event['end'] !== null && $event['end'] <= $event['start']) {
            $errors[] = 'Zeile '.$lineNumber.': DTEND liegt nicht nach DTSTART';
        }
    }

    /**
     * Validiert die Syntax einer RRULE.
     *
     * @param  array{name: string, params: array<string, string>, value: string}  $property  Zerlegte RRULE.
     * @param  int  $lineNumber  Ursprüngliche Zeilennummer.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     */
    private function validateRRule(array $property, int $lineNumber, array &$errors): void
    {
        $parts = [];
        foreach (explode(';', $property['value']) as $entry) {
            $equals = strpos($entry, '=');
            if ($equals === false) {
                $errors[] = 'Zeile '.$lineNumber.': Ungültiger RRULE-Teil '.$entry;

                continue;
            }
            $key = strtoupper(substr($entry, 0, $equals));
            $value = substr($entry, $equals + 1);
            if (isset($parts[$key])) {
                $errors[] = 'Zeile '.$lineNumber.': RRULE-Teil '.$key.' ist doppelt vorhanden';
            }
            $parts[$key] = $value;
            $this->validateRRulePart($key, $value, $lineNumber, $errors);
        }
        if (! isset($parts['FREQ'])) {
            $errors[] = 'Zeile '.$lineNumber.': RRULE ohne FREQ';
        }
        if (isset($parts['COUNT'], $parts['UNTIL'])) {
            $errors[] = 'Zeile '.$lineNumber.': RRULE darf nicht zugleich COUNT und UNTIL enthalten';
        }
    }

    /**
     * Validiert einen einzelnen RRULE-Teil.
     *
     * @param  string  $key  Name des RRULE-Teils.
     * @param  string  $value  Wert des RRULE-Teils.
     * @param  int  $lineNumber  Ursprüngliche Zeilennummer.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     */
    private function validateRRulePart(string $key, string $value, int $lineNumber, array &$errors): void
    {
        if ($key === 'FREQ') {
            if (! isset(self::FREQUENCIES[$value])) {
                $errors[] = 'Zeile '.$lineNumber.': Unbekannte RRULE-FREQ '.$value;
            }

            return;
        }
        if ($key === 'WKST') {
            if (! isset(self::WEEKDAYS[$value])) {
                $errors[] = 'Zeile '.$lineNumber.': Ungültiger RRULE-WKST '.$value;
            }

            return;
        }
        if ($key === 'BYDAY') {
            $this->validateByDay($value, $lineNumber, $errors);

            return;
        }
        if ($key === 'UNTIL') {
            if (! $this->isUtcDateTime($value) && preg_match('/^\d{8}$/', $value) !== 1) {
                $errors[] = 'Zeile '.$lineNumber.': RRULE-UNTIL muss eine UTC-Zeitangabe mit Z oder ein Datum sein';
            }

            return;
        }
        if (isset(self::NUMERIC_RULE_PARTS[$key])) {
            $this->validateNumericRulePart($key, $value, self::NUMERIC_RULE_PARTS[$key], $lineNumber, $errors);

            return;
        }
        $errors[] = 'Zeile '.$lineNumber.': Unbekannter RRULE-Teil '.$key;
    }

    /**
     * Validiert eine kommaseparierte Liste numerischer RRULE-Werte.
     *
     * @param  string  $key  Name des RRULE-Teils.
     * @param  string  $value  Kommaseparierte Werte.
     * @param  array{min: int, max: int}  $range  Erlaubter Wertebereich.
     * @param  int  $lineNumber  Ursprüngliche Zeilennummer.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     */
    private function validateNumericRulePart(string $key, string $value, array $range, int $lineNumber, array &$errors): void
    {
        foreach (explode(',', $value) as $entry) {
            if (preg_match('/^-?\d+$/', $entry) !== 1) {
                $errors[] = 'Zeile '.$lineNumber.': Ungültiger RRULE-Wert '.$key.'='.$entry;

                continue;
            }
            $number = (int) $entry;
            if ($number < $range['min'] || $number > $range['max'] || $number === 0 && $key !== 'BYSECOND' && $key !== 'BYMINUTE') {
                $errors[] = 'Zeile '.$lineNumber.': RRULE-Wert '.$key.'='.$entry.' liegt außerhalb des Wertebereichs';
            }
        }
    }

    /**
     * Validiert BYDAY in der Form [[+|-]n]<Wochentag>.
     *
     * @param  string  $value  Kommaseparierte Wochentage.
     * @param  int  $lineNumber  Ursprüngliche Zeilennummer.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     */
    private function validateByDay(string $value, int $lineNumber, array &$errors): void
    {
        foreach (explode(',', $value) as $entry) {
            if (preg_match('/^([+-]?\d{1,2})?(MO|TU|WE|TH|FR|SA|SU)$/', $entry, $matches) !== 1) {
                $errors[] = 'Zeile '.$lineNumber.': Ungültiger RRULE-BYDAY-Wert '.$entry;

                continue;
            }
            if ($matches[1] !== '') {
                $ordinal = abs((int) $matches[1]);
                if ($ordinal === 0 || $ordinal > 53) {
                    $errors[] = 'Zeile '.$lineNumber.': Ungültiger RRULE-BYDAY-Ordinalwert '.$entry;
                }
            }
        }
    }

    /**
     * Validiert EXDATE- und RDATE-Listen.
     *
     * @param  string  $name  Eigenschaftsname für die Fehlermeldung.
     * @param  array{name: string, params: array<string, string>, value: string}  $property  Zerlegte Eigenschaft.
     * @param  array<string, true>  $timeZones  Bekannte Zeitzonenbezeichner.
     * @param  int  $lineNumber  Ursprüngliche Zeilennummer.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     */
    private function validateDateList(string $name, array $property, array $timeZones, int $lineNumber, array &$errors): void
    {
        $isDate = ($property['params']['VALUE'] ?? '') === 'DATE';
        $timeZone = $property['params']['TZID'] ?? '';
        if ($timeZone !== '' && ! isset($timeZones[$timeZone])) {
            $errors[] = 'Zeile '.$lineNumber.': TZID '.$timeZone.' hat keine zugehörige VTIMEZONE';
        }
        foreach (explode(',', $property['value']) as $entry) {
            if ($isDate) {
                if (! $this->isValidDate($entry)) {
                    $errors[] = 'Zeile '.$lineNumber.': '.$name.' enthält ein ungültiges Datum '.$entry;
                }

                continue;
            }
            if (str_ends_with($entry, 'Z')) {
                if (! $this->isUtcDateTime($entry)) {
                    $errors[] = 'Zeile '.$lineNumber.': '.$name.' enthält eine ungültige UTC-Zeit '.$entry;
                }

                continue;
            }
            if ($timeZone === '' || ! $this->isLocalDateTime($entry)) {
                $errors[] = 'Zeile '.$lineNumber.': '.$name.' benötigt pro Datum Z oder TZID mit VTIMEZONE';
            }
        }
    }
}
