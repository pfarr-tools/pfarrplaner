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

namespace Tests\Unit\Configuration;

use App\Services\LiturgyService;
use FilesystemIterator;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;
use Tests\TestCase;

/**
 * Auditiert prozessweite Statics, die zur Laufzeit beschrieben werden.
 *
 * Der Test erkennt neue oder geänderte statische Zustände in der Anwendung,
 * weil jeder Lauf die tatsächlich vorhandenen Schreibzugriffe mit einem
 * dokumentierten Katalog abgleicht. Ein neuer Eintrag ist damit ein
 * Review-Anlass und wird nicht stillschweigend akzeptiert.
 */
class OctaneStaticStateAuditTest extends TestCase
{
    /**
     * Dokumentierte Statics mit Schreibzugriff zur Laufzeit.
     *
     * Der Schlüssel ist der kurze Klassen- und Eigenschaftsname, wie ihn der
     * Token-Scan liefert. `carries_user_data` muss für alle prozessweiten
     * Zustände false sein, weil Octane diese Statics nicht zwischen Requests
     * zurücksetzt.
     *
     * @var array<string, array{rationale: string, carries_user_data: bool}>
     */
    private const STATIC_WRITE_AUDIT = [
        'LiturgyService::$instance' => [
            'rationale' => 'Stateless Singleton ohne Instanz-Eigenschaften; hält keine Request- oder Benutzerdaten.',
            'carries_user_data' => false,
        ],
        'LiturgyService::$calendars' => [
            'rationale' => 'Prozess-Cache mit öffentlichen Liturgiedaten, Schlüssel ist das liturgische Jahr.',
            'carries_user_data' => false,
        ],
        'LiturgyService::$lectionaryYears' => [
            'rationale' => 'Prozess-Cache mit öffentlichen Lesejahren, Schlüssel ist das liturgische Jahr.',
            'carries_user_data' => false,
        ],
        'QueryLogService::$logFile' => [
            'rationale' => 'Gecachter Dateipfad innerhalb des Storage-Verzeichnisses, kein Benutzer- oder Mandantenbezug.',
            'carries_user_data' => false,
        ],
        'EncryptedAttribute::$encrypter' => [
            'rationale' => 'Geteilter Encrypter aus APP_KEY, unabhängig vom aktuellen Request.',
            'carries_user_data' => false,
        ],
        'ReferenceParser::$instance' => [
            'rationale' => 'Singleton des Vendor-Parsers ohne anwenderseitige Instanz-Eigenschaften.',
            'carries_user_data' => false,
        ],
        'Sanctum::$accessTokenAuthenticationCallback' => [
            'rationale' => 'Beim Anwendungsstart gesetzte reine Token-Prüfregel ohne Request- oder Benutzerbezug.',
            'carries_user_data' => false,
        ],
    ];

    /**
     * Alle zur Laufzeit beschriebenen Statics sind im Audit-Katalog erfasst.
     */
    public function test_all_runtime_writes_to_statics_are_documented(): void
    {
        $found = $this->findStaticWrites(app_path());
        $documented = array_keys(self::STATIC_WRITE_AUDIT);
        sort($documented);

        self::assertSame(
            $documented,
            $found,
            'Neue oder verschwundene statische Schreibzugriffe: Bitte den Audit-Katalog in OctaneStaticStateAuditTest prüfen und aktualisieren.'
        );
    }

    /**
     * Die dokumentierten Statics sind ausdrücklich als benutzerfrei bewertet.
     */
    public function test_documented_statics_are_reviewed_as_not_carrying_user_data(): void
    {
        $expected = $this->expectedUserDataFlag();
        foreach (self::STATIC_WRITE_AUDIT as $name => $review) {
            self::assertSame(
                $expected,
                $review['carries_user_data'],
                sprintf('%s trägt Benutzerdaten und darf nicht prozessweit gehalten werden.', $name)
            );
            self::assertGreaterThan(
                20,
                strlen($review['rationale']),
                sprintf('%s benötigt eine nachvollziehbare Begründung im Audit-Katalog.', $name)
            );
        }
    }

    /**
     * Erwarteter Wert des Benutzerdaten-Flags im Audit-Katalog.
     *
     * Octane setzt prozessweite Statics nicht zwischen Requests zurück. Ein
     * dokumentierter Eintrag darf deshalb keine Benutzerdaten tragen.
     *
     * @return bool Erwarteter Flag-Wert.
     */
    private function expectedUserDataFlag(): bool
    {
        return false;
    }

    /**
     * Das Liturgie-Singleton besitzt keine Instanz-Eigenschaften.
     */
    public function test_liturgy_singleton_is_stateless(): void
    {
        $reflection = new ReflectionClass(LiturgyService::class);
        $instanceProperties = [];
        foreach ($reflection->getProperties() as $property) {
            if (! $property->isStatic()) {
                $instanceProperties[] = $property->getName();
            }
        }

        self::assertSame([], $instanceProperties, 'LiturgyService darf keine Instanz-Eigenschaften erhalten.');
        self::assertSame($reflection->getMethod('getInstance')->invoke(null), $reflection->getMethod('getInstance')->invoke(null));
    }

    /**
     * Die Liturgie-Caches sind ausschließlich nach liturgischem Jahr keyed.
     */
    public function test_liturgy_caches_are_keyed_by_liturgical_year_only(): void
    {
        $reflection = new ReflectionClass(LiturgyService::class);
        $calendars = $reflection->getProperty('calendars');
        $lectionaryYears = $reflection->getProperty('lectionaryYears');
        $originalCalendars = $calendars->getValue();
        $originalLectionaryYears = $lectionaryYears->getValue();

        $calendar = ['Tage' => ['2026-12-01' => []]];
        $lectionary = ['Adv' => []];

        try {
            $calendars->setValue(null, [2026 => $calendar]);
            $lectionaryYears->setValue(null, [2026 => $lectionary]);

            self::assertSame($calendar, LiturgyService::getYear(2026));
            self::assertSame($lectionary, LiturgyService::getLectionaryYear(2026));

            $calendarValues = $calendars->getValue();
            if (! is_array($calendarValues)) {
                self::fail('LiturgyService::$calendars muss ein Array sein.');
            }
            $lectionaryValues = $lectionaryYears->getValue();
            if (! is_array($lectionaryValues)) {
                self::fail('LiturgyService::$lectionaryYears muss ein Array sein.');
            }

            self::assertSame([2026], array_keys($calendarValues));
            self::assertSame([2026], array_keys($lectionaryValues));
        } finally {
            $calendars->setValue(null, $originalCalendars);
            $lectionaryYears->setValue(null, $originalLectionaryYears);
        }
    }

    /**
     * Statische Schreibzugriffe dürfen keine Benutzer- oder Request-Objekte speichern.
     */
    public function test_static_state_never_stores_authenticatable_or_request_objects(): void
    {
        foreach (self::STATIC_WRITE_AUDIT as $name => $review) {
            $parts = explode('::$', $name);
            $className = 'App\\Services\\'.$parts[0];
            if (! class_exists($className)) {
                $className = 'App\\Casts\\'.$parts[0];
            }
            if (! class_exists($className)) {
                $className = 'App\\Liturgy\\Bible\\'.$parts[0];
            }
            if (! class_exists($className)) {
                $className = 'Laravel\\Sanctum\\'.$parts[0];
            }
            if (! class_exists($className)) {
                self::fail(sprintf('Klasse für %s wurde im Audit nicht gefunden.', $name));
            }

            $reflection = new ReflectionClass($className);
            if (! $reflection->hasProperty($parts[1])) {
                continue;
            }

            $property = $reflection->getProperty($parts[1]);
            self::assertFalse(
                $this->containsForbiddenState($property->getValue(), 0),
                sprintf('%s hält einen authentifizierten Benutzer oder einen Request.', $name)
            );
        }
    }

    /**
     * Prüft rekursiv, ob ein statischer Wert Benutzer- oder Request-Objekte enthält.
     *
     * @param  mixed  $value  Zu prüfender Wert.
     * @param  int  $depth  Aktuelle Rekursionstiefe.
     * @return bool True bei verbotenem Zustand.
     */
    private function containsForbiddenState(mixed $value, int $depth): bool
    {
        if ($value instanceof Authenticatable || $value instanceof Request) {
            return true;
        }
        if ($depth >= 4 || ! is_array($value)) {
            return false;
        }
        foreach ($value as $item) {
            if ($this->containsForbiddenState($item, $depth + 1)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Findet alle Schreibzugriffe auf statische Properties unter einem Verzeichnis.
     *
     * @param  string  $directory  Zu durchsuchendes PHP-Quellverzeichnis.
     * @return list<string> Sortierte, klassenqualifizierte Property-Namen.
     */
    private function findStaticWrites(string $directory): array
    {
        /** @var array<string, true> $writes */
        $writes = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $contents = file_get_contents($file->getPathname());
            if ($contents === false) {
                continue;
            }
            foreach ($this->scanTokens(token_get_all($contents)) as $write) {
                $writes[$write] = true;
            }
        }

        $result = array_keys($writes);
        sort($result);

        return $result;
    }

    /**
     * Erkennt Zuweisungen an `self::$x`, `static::$x` und `Klasse::$x` im Tokenstrom.
     *
     * @param  list<array{int, string, int}|string>  $tokens  Tokenstrom einer PHP-Datei.
     * @return list<string> Gefundene, klassenqualifizierte Property-Namen.
     */
    private function scanTokens(array $tokens): array
    {
        /** @var list<string> $writes */
        $writes = [];
        $currentClass = '';
        $expectClass = false;
        $tokenCount = count($tokens);

        for ($i = 0; $i < $tokenCount; $i++) {
            $token = $tokens[$i];

            if (is_array($token) && $token[0] === T_CLASS && ! $this->isClassConstant($tokens, $i)) {
                $expectClass = true;
                $currentClass = '';

                continue;
            }
            if ($expectClass) {
                if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                if (is_array($token) && $token[0] === T_STRING) {
                    $currentClass = $token[1];
                }
                $expectClass = false;
            }

            if (! is_array($token) || $token[0] !== T_VARIABLE) {
                continue;
            }

            $doubleColonIndex = $this->previousSignificantIndex($tokens, $i - 1);
            if ($doubleColonIndex === null) {
                continue;
            }
            $before = $tokens[$doubleColonIndex];
            if (! $this->isDoubleColon($before)) {
                continue;
            }

            $ownerIndex = $this->previousSignificantIndex($tokens, $doubleColonIndex - 1);
            if ($ownerIndex === null) {
                continue;
            }
            $owner = $tokens[$ownerIndex];
            if (! is_array($owner)) {
                continue;
            }

            $ownerName = $this->staticOwnerName($owner, $currentClass);
            if ($ownerName === null) {
                continue;
            }

            if (! $this->isStaticWrite($tokens, $i)) {
                continue;
            }

            $writes[] = $ownerName.'::$'.substr($token[1], 1);
        }

        return $writes;
    }

    /**
     * Prüft, ob ein `class`-Token zu `Foo::class` gehört und daher keine Klasse einleitet.
     *
     * @param  list<array{int, string, int}|string>  $tokens  Tokenstrom.
     * @param  int  $index  Position des `class`-Tokens.
     * @return bool True bei einer Klassenkonstante.
     */
    private function isClassConstant(array $tokens, int $index): bool
    {
        $before = $this->previousSignificantToken($tokens, $index - 1);

        return $before !== null && $this->isDoubleColon($before);
    }

    /**
     * Liefert den letzten signifikanten Token vor einer Position.
     *
     * @param  list<array{int, string, int}|string>  $tokens  Tokenstrom.
     * @param  int  $index  Position, vor der gesucht wird.
     * @return array{int, string, int}|string|null Token oder null am Dateianfang.
     */
    private function previousSignificantToken(array $tokens, int $index): string|array|null
    {
        for ($i = $index; $i >= 0; $i--) {
            $token = $tokens[$i];
            if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return $token;
        }

        return null;
    }

    /**
     * Liefert den Index des letzten signifikanten Tokens vor einer Position.
     *
     * @param  list<array{int, string, int}|string>  $tokens  Tokenstrom.
     * @param  int  $index  Position, vor der gesucht wird.
     * @return int|null Token-Index oder null am Dateianfang.
     */
    private function previousSignificantIndex(array $tokens, int $index): ?int
    {
        for ($i = $index; $i >= 0; $i--) {
            $token = $tokens[$i];
            if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return $i;
        }

        return null;
    }

    /**
     * Erkennt den Doppelpunkt-Operator in beiden Token-Darstellungen.
     *
     * @param  array{int, string, int}|string  $token  Zu prüfender Token.
     * @return bool True bei `::`.
     */
    private function isDoubleColon(string|array $token): bool
    {
        return $token === '::' || (is_array($token) && $token[0] === T_DOUBLE_COLON);
    }

    /**
     * Bestimmt den Eigentümer einer statischen Eigenschaft.
     *
     * @param  array{int, string, int}  $owner  Token vor dem Doppelpunkt.
     * @param  string  $currentClass  Aktuell deklarierte Klasse.
     * @return string|null Klassenname oder null bei einem nicht statischen Zugriff.
     */
    private function staticOwnerName(array $owner, string $currentClass): ?string
    {
        if ($owner[0] === T_STATIC) {
            return $currentClass;
        }
        if ($owner[0] === T_STRING) {
            $name = strtolower($owner[1]);
            if (in_array($name, ['self', 'static', 'parent'], true)) {
                return $currentClass;
            }

            return $owner[1];
        }
        if (defined('T_NAME_QUALIFIED') && $owner[0] === T_NAME_QUALIFIED) {
            return substr($owner[1], (int) strrpos($owner[1], '\\') + 1);
        }

        return null;
    }

    /**
     * Prüft, ob nach der Property eine Zuweisung folgt.
     *
     * @param  list<array{int, string, int}|string>  $tokens  Tokenstrom.
     * @param  int  $index  Position der Property.
     * @return bool True bei einer direkten Zuweisung.
     */
    private function isStaticWrite(array $tokens, int $index): bool
    {
        $depth = 0;
        $tokenCount = count($tokens);
        for ($i = $index + 1; $i < $tokenCount; $i++) {
            $token = $tokens[$i];
            if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            if (is_array($token)) {
                if ($depth > 0) {
                    continue;
                }

                return false;
            }
            if ($depth > 0) {
                if ($token === '[') {
                    $depth++;
                } elseif ($token === ']') {
                    $depth--;
                }

                continue;
            }
            if ($token === '[') {
                $depth = 1;

                continue;
            }
            if ($token === '=') {
                return true;
            }

            return false;
        }

        return false;
    }
}
