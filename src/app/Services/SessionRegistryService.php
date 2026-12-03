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

namespace App\Services;

use App\Models\People\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Verwaltet die serverseitigen Sitzungen eines Kontos über den Datenbanktreiber.
 *
 * Die Registry speichert nur einen aus dem User-Agent abgeleiteten, nicht
 * identifizierenden Gerätenamen in der Sitzung. Rohdaten wie IP-Adressen oder
 * vollständige User-Agent-Zeichenketten werden weder gespeichert noch geloggt.
 */
class SessionRegistryService
{
    /** Sitzungsschlüssel für den Beginn der authentifizierten Sitzung. */
    public const STARTED_AT_KEY = 'security.session.started_at';

    /** Sitzungsschlüssel für die lesbare, nicht identifizierende Gerätebezeichnung. */
    public const LABEL_KEY = 'security.session.label';

    /**
     * Prüft, ob Sitzungen gezählt, aufgelistet und widerrufen werden können.
     *
     * @return bool True bei Datenbanksitzungen auf derselben Verbindung wie die Anwendung.
     */
    public function isSupported(): bool
    {
        if (config('session.driver') !== 'database') {
            return false;
        }

        $connection = config('session.connection');
        if (is_string($connection) && $connection !== '') {
            return $connection === config('database.default');
        }

        return true;
    }

    /**
     * Markiert eine neu authentifizierte Sitzung und begrenzt parallele Sitzungen.
     *
     * Bereits markierte Sitzungen werden nicht erneut beschränkt, damit ein
     * Widerruf nach einem Faktorwechsel nicht durch die nächste Anfrage rückgängig
     * gemacht wird.
     *
     * @param  Request  $request  Aktuelle Anfrage mit gestarteter Sitzung.
     * @param  User  $user  Angemeldetes Benutzerkonto.
     */
    public function initialize(Request $request, User $user): void
    {
        $startedAt = $request->session()->get(self::STARTED_AT_KEY);
        if (is_numeric($startedAt)) {
            return;
        }

        $request->session()->put(self::STARTED_AT_KEY, now()->timestamp);
        $request->session()->put(self::LABEL_KEY, $this->deviceLabel($request));
        $this->limitConcurrentSessions($request, $user);
    }

    /**
     * Prüft, ob die absolute maximale Sitzungslebensdauer überschritten ist.
     *
     * @param  Request  $request  Aktuelle Anfrage mit gestarteter Sitzung.
     * @return bool True, wenn die Sitzung unabhängig von der Aktivität abgelaufen ist.
     */
    public function absoluteLifetimeExpired(Request $request): bool
    {
        $startedAt = $this->timestampFromMixed($request->session()->get(self::STARTED_AT_KEY));
        if ($startedAt === null) {
            return false;
        }

        $configured = config('session.absolute_lifetime');
        $minutes = is_numeric($configured) ? (int) $configured : 480;

        return now()->getTimestamp() - $startedAt >= $minutes * 60;
    }

    /**
     * Liefert die gespeicherten Sitzungen eines Kontos für die Verwaltungsansicht.
     *
     * @param  User  $target  Konto, dessen Sitzungen angezeigt werden sollen.
     * @param  Request  $request  Anfrage der betrachtenden Person.
     * @return list<array{id: string, startedAt: string|null, lastActivity: string, label: string, current: bool}> Sitzungen, absteigend nach Aktivität.
     */
    public function list(User $target, Request $request): array
    {
        $currentId = $request->session()->getId();
        $requestUser = $request->user();
        $isSelf = $requestUser instanceof User
            && $this->sameKey($requestUser->getKey(), $target->getKey());

        /** @var list<array{id: string, startedAt: string|null, lastActivity: string, label: string, current: bool}> $sessions */
        $sessions = [];

        if ($this->isSupported()) {
            /** @var iterable<object{id: mixed, last_activity: mixed, payload: mixed}> $rows */
            $rows = $this->queryFor($target)->orderByDesc('last_activity')->get();
            foreach ($rows as $row) {
                $id = $this->stringValue($row->id);
                $data = $this->payloadData($this->stringValue($row->payload));
                $startedAt = $this->timestampFromMixed($data[self::STARTED_AT_KEY] ?? null);
                $label = $data[self::LABEL_KEY] ?? null;
                $lastActivity = $this->timestampFromMixed($row->last_activity) ?? now()->getTimestamp();

                $sessions[] = [
                    'id' => $id,
                    'startedAt' => $startedAt !== null ? $this->formatTimestamp($startedAt) : null,
                    'lastActivity' => $this->formatTimestamp($lastActivity),
                    'label' => $this->safeLabel($label),
                    'current' => hash_equals($currentId, $id),
                ];
            }
        }

        if ($isSelf && ! $this->containsId($sessions, $currentId)) {
            $startedAt = $this->timestampFromMixed($request->session()->get(self::STARTED_AT_KEY));
            $label = $request->session()->get(self::LABEL_KEY);
            $sessions[] = [
                'id' => $currentId,
                'startedAt' => $startedAt !== null ? $this->formatTimestamp($startedAt) : null,
                'lastActivity' => $this->formatTimestamp(now()->getTimestamp()),
                'label' => $this->safeLabel($label),
                'current' => true,
            ];
        }

        usort($sessions, static function (array $left, array $right): int {
            return strcmp($right['lastActivity'], $left['lastActivity']);
        });

        return $sessions;
    }

    /**
     * Beendet eine einzelne Sitzung des Ziels, niemals jedoch die aktuelle Sitzung.
     *
     * @param  User  $target  Konto, dessen Sitzung beendet werden soll.
     * @param  string  $sessionId  Kennung der zu entfernenden Sitzung.
     * @param  Request  $request  Anfrage mit der aktuellen Sitzungskennung.
     * @return bool True, wenn eine Sitzung entfernt wurde.
     */
    public function terminate(User $target, string $sessionId, Request $request): bool
    {
        if (! $this->isSupported() || hash_equals($request->session()->getId(), $sessionId)) {
            return false;
        }

        return $this->queryFor($target)->where('id', $sessionId)->delete() > 0;
    }

    /**
     * Beendet alle Sitzungen des Ziels, optional mit Ausnahme der aktuellen Sitzung.
     *
     * @param  User  $target  Konto, dessen Sitzungen beendet werden sollen.
     * @param  Request  $request  Anfrage mit der aktuellen Sitzungskennung.
     * @param  bool  $keepCurrent  Aktuelle Sitzung erhalten, etwa beim Selbstbedienungsabbruch.
     * @return int Zahl der entfernten Sitzungen.
     */
    public function terminateAll(User $target, Request $request, bool $keepCurrent): int
    {
        if (! $this->isSupported()) {
            return 0;
        }

        $query = $this->queryFor($target);
        if ($keepCurrent) {
            $query->where('id', '!=', $request->session()->getId());
        }

        return $query->delete();
    }

    /**
     * Widerruft alle fremden Sitzungen nach einer Änderung eines Anmeldefaktors.
     *
     * @param  Request  $request  Anfrage mit der aktuellen Sitzungskennung.
     * @param  User  $user  Konto, dessen Faktor geändert wurde.
     */
    public function terminateOtherSessions(Request $request, User $user): void
    {
        $this->terminateAll($user, $request, true);
    }

    /**
     * Entfernt ältere Sitzungen, die die konfigurierte Höchstzahl überschreiten.
     *
     * @param  Request  $request  Anfrage mit der neuen Sitzungskennung.
     * @param  User  $user  Konto, das sich neu angemeldet hat.
     */
    private function limitConcurrentSessions(Request $request, User $user): void
    {
        if (! $this->isSupported()) {
            return;
        }

        $configured = config('session.max_concurrent_sessions');
        $limit = is_numeric($configured) ? (int) $configured : 3;
        $keep = max(0, $limit - 1);
        $currentId = $request->session()->getId();

        // SQLite erlaubt OFFSET nur zusammen mit LIMIT; das Abschneiden erfolgt
        // daher bewusst im PHP und nicht in der Datenbankabfrage.
        /** @var iterable<mixed> $olderIds */
        $olderIds = $this->queryFor($user)
            ->where('id', '!=', $currentId)
            ->orderByDesc('last_activity')
            ->pluck('id');
        $allIds = [];
        foreach ($olderIds as $id) {
            if (is_string($id) || is_int($id)) {
                $allIds[] = (string) $id;
            }
        }
        $ids = array_slice($allIds, $keep);

        if ($ids !== []) {
            $this->queryFor($user)->whereIn('id', $ids)->delete();
        }
    }

    /**
     * Liefert die Sitzungstabelle auf der konfigurierten Datenbankverbindung.
     *
     * @param  User  $user  Konto, auf das die Abfrage eingeschränkt wird.
     * @return Builder Abfrage für die Sitzungen des Kontos.
     */
    private function queryFor(User $user): Builder
    {
        $configuredConnection = config('session.connection');
        $connectionName = is_string($configuredConnection) && $configuredConnection !== ''
            ? $configuredConnection
            : null;
        $configuredTable = config('session.table', 'sessions');
        $table = is_string($configuredTable) && $configuredTable !== '' ? $configuredTable : 'sessions';

        return DB::connection($connectionName)
            ->table($table)
            ->where('user_id', $user->getKey());
    }

    /**
     * Erzeugt eine nicht identifizierende Gerätebezeichnung aus dem User-Agent.
     *
     * @param  Request  $request  Aktuelle Anfrage.
     * @return string Zusammengesetzte Bezeichnung ohne Versionen oder Rohwerte.
     */
    private function deviceLabel(Request $request): string
    {
        $userAgent = $request->userAgent();
        if (! is_string($userAgent) || $userAgent === '') {
            return 'Unbekanntes Gerät';
        }

        $platform = match (true) {
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'iPhone') || str_contains($userAgent, 'iPad') => 'Apple-Gerät',
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Mac OS X') => 'macOS',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => 'Gerät',
        };
        $browser = match (true) {
            str_contains($userAgent, 'Edg/') => 'Edge',
            str_contains($userAgent, 'Chrome/') => 'Chrome',
            str_contains($userAgent, 'Firefox/') => 'Firefox',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => 'Browser',
        };

        return $browser.' auf '.$platform;
    }

    /**
     * Liest die für die Anzeige relevanten Schlüssel aus einer Sitzungsnutzlast.
     *
     * @param  string  $payload  Serialisierte Sitzungsnutzlast aus der Datenbank.
     * @return array<string, mixed> Dekodierte Nutzlast mit Zeichenketten-Schlüsseln oder ein leeres Array.
     */
    private function payloadData(string $payload): array
    {
        if (! str_starts_with($payload, 'a:')) {
            return [];
        }

        $decoded = unserialize($payload, ['allowed_classes' => false]);
        if (! is_array($decoded)) {
            return [];
        }

        $data = [];
        foreach ($decoded as $key => $value) {
            if (is_string($key)) {
                $data[$key] = $value;
            }
        }

        return $data;
    }

    /**
     * Vergleicht zwei Kennungen aus Modell und Sitzung ohne unsichere Typumwandlung.
     *
     * @param  mixed  $left  Kennung aus der Anfrage.
     * @param  mixed  $right  Kennung des betrachteten Kontos.
     * @return bool True, wenn beide Kennungen als Zeichenkette übereinstimmen.
     */
    private function sameKey(mixed $left, mixed $right): bool
    {
        if (! (is_int($left) || is_string($left)) || ! (is_int($right) || is_string($right))) {
            return false;
        }

        return (string) $left === (string) $right;
    }

    /**
     * Wandelt einen skalaren Datenbankwert in eine Zeichenkette um.
     *
     * @param  mixed  $value  Wert aus der Sitzungstabelle.
     * @return string Lesbare Zeichenkette oder ein leerer Ersatzwert bei ungeeignetem Typ.
     */
    private function stringValue(mixed $value): string
    {
        return is_int($value) || is_float($value) || is_string($value) ? (string) $value : '';
    }

    /**
     * Liest einen UNIX-Zeitstempel aus einem gemischten Sitzungswert.
     *
     * @param  mixed  $value  Gespeicherter Zeitstempel.
     * @return int|null Zeitstempel oder null bei fehlendem beziehungsweise ungültigem Wert.
     */
    private function timestampFromMixed(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * Formatiert einen Zeitstempel für die Anzeige im Backend.
     *
     * @param  int  $timestamp  UNIX-Zeitstempel in UTC.
     * @return string ISO-8601-Zeichenkette.
     */
    private function formatTimestamp(int $timestamp): string
    {
        return Carbon::createFromTimestamp($timestamp)->toIso8601String();
    }

    /**
     * Lässt nur selbst erzeugte Gerätebezeichnungen zur Anzeige zu.
     *
     * Ältere oder manipulierte Nutzlasten können daher keine Rohdaten aus
     * User-Agent oder Adresse in die Oberfläche einschleusen.
     *
     * @param  mixed  $label  Gespeicherte Bezeichnung.
     * @return string Freigegebene Bezeichnung oder ein neutraler Ersatz.
     */
    private function safeLabel(mixed $label): string
    {
        if (
            is_string($label)
            && preg_match('/^(Edge|Chrome|Firefox|Safari|Browser) auf (Android|Apple-Gerät|Windows|macOS|Linux|Gerät)$/u', $label) === 1
        ) {
            return $label;
        }

        return 'Sitzung';
    }

    /**
     * Prüft, ob eine Sitzungskennung bereits in der Liste enthalten ist.
     *
     * @param  list<array{id: string, startedAt: string|null, lastActivity: string, label: string, current: bool}>  $sessions  Sitzungsliste.
     * @param  string  $id  Gesuchte Sitzungskennung.
     * @return bool True bei vorhandener Kennung.
     */
    private function containsId(array $sessions, string $id): bool
    {
        foreach ($sessions as $session) {
            if (hash_equals($session['id'], $id)) {
                return true;
            }
        }

        return false;
    }
}
