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

namespace Tests\Feature;

use App\Calendar\Data\CalendarEntryData;
use App\Calendar\Enums\CalendarEntryStatus;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Calendar\Exports\IcsFeedService;
use App\Calendar\Serialization\ICalendarSerializer;
use App\Models\Calendar\CalendarEntry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Property;
use Sabre\VObject\Reader;
use Tests\TestCase;

/**
 * Prüft ICS-Serialisierung, ETags und iCalendar-gerechte Feldausgabe.
 */
class CalendarSerializationFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_timed_event_serializes_deterministically_with_stable_uid_and_etag(): void
    {
        $data = $this->data([
            'title' => "Gottesdienst; mit, Sonderzeichen\nZeile",
            'description' => "Beschreibung\nmit Umbruch",
        ]);
        $serializer = app(ICalendarSerializer::class);
        $created = CarbonImmutable::parse('2026-01-01 08:00:00', 'UTC');
        $updated = CarbonImmutable::parse('2026-01-02 09:00:00', 'UTC');

        $first = $serializer->serializeEntry($data, $created, $updated, 4);
        $second = $serializer->serializeEntry($data, $created, $updated, 4);
        self::assertSame($first, $second);
        self::assertSame($serializer->etag($first), $serializer->etag($second));

        $event = $this->eventFrom($first);
        self::assertSame('Gottesdienst; mit, Sonderzeichen'."\n".'Zeile', $this->value($event, 'SUMMARY'));
        self::assertSame('Beschreibung'."\n".'mit Umbruch', $this->value($event, 'DESCRIPTION'));
        self::assertSame('service-42@pfarrplaner', $this->value($event, 'UID'));
        self::assertSame('20260607T080000Z', $this->raw($event, 'DTSTART'));
        self::assertSame('20260607T090000Z', $this->raw($event, 'DTEND'));
        self::assertSame('20260102T090000Z', $this->raw($event, 'LAST-MODIFIED'));
        self::assertSame('4', $this->value($event, 'SEQUENCE'));
        self::assertSame('OPAQUE', $this->value($event, 'TRANSP'));
        self::assertSame('CONFIRMED', $this->value($event, 'STATUS'));
    }

    public function test_all_day_event_uses_exclusive_end_date_and_cancelled_status(): void
    {
        $data = $this->data([
            'all_day' => true,
            'starts_at' => CarbonImmutable::parse('2026-07-01 00:00:00', 'Europe/Berlin'),
            'ends_at' => CarbonImmutable::parse('2026-07-03 00:00:00', 'Europe/Berlin'),
            'status' => CalendarEntryStatus::CANCELLED,
            'busy' => false,
        ]);
        $serialized = app(ICalendarSerializer::class)->serializeEntry($data);
        $event = $this->eventFrom($serialized);

        $dtStart = $this->property($event, 'DTSTART');
        self::assertSame('DATE', $this->stringValue($dtStart['VALUE']));
        self::assertSame('20260701', $this->raw($event, 'DTSTART'));
        self::assertSame('20260703', $this->raw($event, 'DTEND'));
        self::assertSame('CANCELLED', $this->value($event, 'STATUS'));
        self::assertSame('TRANSPARENT', $this->value($event, 'TRANSP'));
    }

    public function test_model_uses_uuid_as_uid_and_feed_service_returns_etag(): void
    {
        $entry = new CalendarEntry;
        $entry->applyData($this->data());
        $entry->save();
        $serializer = app(ICalendarSerializer::class);
        $feed = app(IcsFeedService::class)->render(collect([$entry]));
        $event = $this->eventFrom($feed->content);

        self::assertSame($entry->uuid.'@pfarrplaner', $this->value($event, 'UID'));
        self::assertSame($serializer->etag($feed->content), $feed->etag);
        self::assertStringContainsString('BEGIN:VCALENDAR', $feed->content);
    }

    private function eventFrom(string $serialized): VEvent
    {
        $calendar = Reader::read($serialized);
        $components = array_values(array_filter(
            $calendar->getComponents(),
            static fn (mixed $component): bool => $component instanceof VEvent,
        ));
        self::assertNotEmpty($components);
        $event = $components[0] ?? null;
        self::assertInstanceOf(VEvent::class, $event);

        return $event;
    }

    private function property(VEvent $event, string $name): Property
    {
        $properties = $event->select($name);
        self::assertNotEmpty($properties);
        $property = $properties[0] ?? null;
        self::assertInstanceOf(Property::class, $property);

        return $property;
    }

    private function value(VEvent $event, string $name): string
    {
        return $this->stringValue($this->property($event, $name));
    }

    private function raw(VEvent $event, string $name): string
    {
        return $this->property($event, $name)->getRawMimeDirValue();
    }

    private function stringValue(mixed $value): string
    {
        self::assertTrue(is_scalar($value) || $value instanceof \Stringable);

        return (string) $value;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function data(array $overrides = []): CalendarEntryData
    {
        return CalendarEntryData::fromArray(array_merge([
            'source_type' => 'service',
            'source_id' => '42',
            'source_key' => '',
            'type' => 'service',
            'title' => 'Gottesdienst',
            'description' => 'Beschreibung',
            'location' => 'Kirche',
            'starts_at' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin'),
            'ends_at' => CarbonImmutable::parse('2026-06-07 11:00:00', 'Europe/Berlin'),
            'all_day' => false,
            'timezone' => 'Europe/Berlin',
            'status' => CalendarEntryStatus::CONFIRMED,
            'busy' => true,
            'visibility' => CalendarEntryVisibility::PUBLIC,
            'categories' => ['Gottesdienst'],
        ], $overrides));
    }
}
