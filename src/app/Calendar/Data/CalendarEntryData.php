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

namespace App\Calendar\Data;

use App\Calendar\Enums\CalendarEntryStatus;
use App\Calendar\Enums\CalendarEntryVisibility;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Typisierte, von Eloquent und CalDAV unabhängige Nutzlast eines Kalendereintrags.
 *
 * Der Content-Hash wird deterministisch aus allen fachlichen Feldern gebildet,
 * sodass wiederholte Projektionen unveränderter Daten keine Revision erzeugen.
 */
final readonly class CalendarEntryData
{
    /**
     * @param  string  $sourceType  Stabiler Quellalias.
     * @param  string  $sourceId  Kennung des fachlichen Datensatzes.
     * @param  string  $sourceKey  Schlüssel für Mehrfacheinträge derselben Quelle.
     * @param  string  $type  Fachlicher Eintragstyp.
     * @param  string  $title  Titel.
     * @param  string  $description  Beschreibung.
     * @param  string  $location  Textuelle Ortsangabe.
     * @param  CarbonImmutable  $startsAt  Beginn in UTC.
     * @param  CarbonImmutable  $endsAt  Exklusives Ende in UTC.
     * @param  bool  $allDay  Ob der Eintrag ganztägig ist.
     * @param  string  $timezone  Anzeige-Zeitzone.
     * @param  CalendarEntryStatus  $status  Fachlicher Status.
     * @param  bool  $busy  Ob der Zeitraum belegt ist.
     * @param  CalendarEntryVisibility  $visibility  Sichtbarkeitsklasse.
     * @param  list<string>  $categories  Kategorien.
     * @param  array<string, mixed>  $metadata  Normalisierte Zusatzmetadaten.
     * @param  string|null  $seriesUuid  Stabile Serienkennung.
     * @param  string|null  $recurrenceId  Ursprüngliche Vorkommens-ID.
     * @param  bool  $isException  Ob dieses Vorkommen eine Ausnahme bildet.
     */
    public function __construct(
        public string $sourceType,
        public string $sourceId,
        public string $sourceKey,
        public string $type,
        public string $title,
        public string $description,
        public string $location,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public bool $allDay,
        public string $timezone,
        public CalendarEntryStatus $status,
        public bool $busy,
        public CalendarEntryVisibility $visibility,
        public array $categories = [],
        public array $metadata = [],
        public ?string $seriesUuid = null,
        public ?string $recurrenceId = null,
        public bool $isException = false,
    ) {
        if ($sourceType === '' || $sourceId === '') {
            throw new InvalidArgumentException('Quelltyp und Quell-ID sind erforderlich.');
        }
        if ($endsAt <= $startsAt) {
            throw new InvalidArgumentException('Das Kalenderende muss nach dem Beginn liegen.');
        }
    }

    /**
     * Erzeugt die DTO aus einem Datenarray.
     *
     * @param  array<string, mixed>  $data  Rohdaten eines Projectors.
     */
    public static function fromArray(array $data): self
    {
        $statusValue = $data['status'] ?? CalendarEntryStatus::CONFIRMED;
        $status = $statusValue instanceof CalendarEntryStatus
            ? $statusValue
            : (is_string($statusValue) ? CalendarEntryStatus::from($statusValue) : null);
        $visibilityValue = $data['visibility'] ?? CalendarEntryVisibility::PRIVATE;
        $visibility = $visibilityValue instanceof CalendarEntryVisibility
            ? $visibilityValue
            : (is_string($visibilityValue) ? CalendarEntryVisibility::from($visibilityValue) : null);
        if ($status === null || $visibility === null) {
            throw new InvalidArgumentException('Status oder Sichtbarkeit sind ungültig.');
        }
        $categories = $data['categories'] ?? [];
        $rawMetadata = $data['metadata'] ?? [];
        $metadata = [];
        if (is_array($rawMetadata)) {
            foreach ($rawMetadata as $key => $value) {
                $metadata[(string) $key] = $value;
            }
        }

        return new self(
            sourceType: self::stringValue($data['source_type'] ?? null),
            sourceId: self::stringValue($data['source_id'] ?? null),
            sourceKey: self::stringValue($data['source_key'] ?? ''),
            type: self::stringValue($data['type'] ?? ''),
            title: self::stringValue($data['title'] ?? ''),
            description: self::stringValue($data['description'] ?? ''),
            location: self::stringValue($data['location'] ?? ''),
            startsAt: self::dateValue($data['starts_at'] ?? null),
            endsAt: self::dateValue($data['ends_at'] ?? null),
            allDay: (bool) ($data['all_day'] ?? false),
            timezone: self::stringValue($data['timezone'] ?? 'Europe/Berlin'),
            status: $status,
            busy: (bool) ($data['busy'] ?? true),
            visibility: $visibility,
            categories: is_array($categories) ? array_values(array_filter($categories, 'is_string')) : [],
            metadata: $metadata,
            seriesUuid: isset($data['series_uuid']) ? self::stringValue($data['series_uuid']) : null,
            recurrenceId: isset($data['recurrence_id']) ? self::stringValue($data['recurrence_id']) : null,
            isException: (bool) ($data['is_exception'] ?? false),
        );
    }

    /**
     * Liefert die deterministischen Modellattribute inklusive Content-Hash.
     *
     * @return array<string, mixed>
     */
    public function toAttributes(): array
    {
        return [
            'source_type' => $this->sourceType,
            'source_id' => $this->sourceId,
            'source_key' => $this->sourceKey,
            'type' => $this->type,
            'title' => $this->title,
            'description' => $this->description,
            'location' => $this->location,
            'starts_at' => $this->startsAt->utc(),
            'ends_at' => $this->endsAt->utc(),
            'all_day' => $this->allDay,
            'timezone' => $this->timezone,
            'status' => $this->status,
            'busy' => $this->busy,
            'visibility' => $this->visibility,
            'categories' => $this->categories,
            'metadata' => $this->metadata,
            'series_uuid' => $this->seriesUuid,
            'recurrence_id' => $this->recurrenceId,
            'is_exception' => $this->isException,
            'content_hash' => $this->contentHash(),
        ];
    }

    /**
     * Berechnet einen stabilen SHA-256-Hash über alle fachlichen Inhalte.
     */
    public function contentHash(): string
    {
        $payload = [
            'source_type' => $this->sourceType,
            'source_id' => $this->sourceId,
            'source_key' => $this->sourceKey,
            'type' => $this->type,
            'title' => $this->title,
            'description' => $this->description,
            'location' => $this->location,
            'starts_at' => $this->startsAt->utc()->format('Y-m-d\TH:i:s.uP'),
            'ends_at' => $this->endsAt->utc()->format('Y-m-d\TH:i:s.uP'),
            'all_day' => $this->allDay,
            'timezone' => $this->timezone,
            'status' => $this->status->value,
            'busy' => $this->busy,
            'visibility' => $this->visibility->value,
            'categories' => $this->categories,
            'metadata' => self::normalize($this->metadata),
            'series_uuid' => $this->seriesUuid,
            'recurrence_id' => $this->recurrenceId,
            'is_exception' => $this->isException,
        ];

        return hash('sha256', (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Normalisiert verschachtelte Metadaten für stabile Hashing-Reihenfolgen.
     */
    private static function normalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::normalize(...), $value);
    }

    private static function stringValue(mixed $value): string
    {
        if (! is_scalar($value)) {
            throw new InvalidArgumentException('Textwert erwartet.');
        }

        return (string) $value;
    }

    private static function dateValue(mixed $value): CarbonImmutable
    {
        if ($value instanceof CarbonInterface) {
            return CarbonImmutable::instance($value)->utc();
        }
        if (is_string($value) && $value !== '') {
            return CarbonImmutable::parse($value)->utc();
        }

        throw new InvalidArgumentException('Datumswert erwartet.');
    }
}
