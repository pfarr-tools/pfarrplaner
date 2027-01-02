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
use App\Calendar\Services\CalendarProjectionService;
use App\Models\Calendar\CalendarEntry;
use App\Models\Calendar\ServiceRecurrenceException;
use App\Models\Service;
use App\Support\IcsValidator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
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

    public function test_recurring_series_and_exceptions_serialize_rrule_exdate_and_recurrence_id(): void
    {
        $series = $this->data([
            'series_uuid' => 'service-42',
            'metadata' => [
                'rrule' => 'FREQ=WEEKLY;COUNT=3',
                'exdates' => ['20260614T100000'],
                'rdates' => ['2026-06-20T10:00:00+02:00'],
            ],
        ]);
        $serializer = app(ICalendarSerializer::class);
        $serialized = $serializer->serializeEntry($series);
        $event = $this->eventFrom($serialized);
        self::assertSame('service-42@pfarrplaner', $this->value($event, 'UID'));
        self::assertSame('FREQ=WEEKLY;COUNT=3', $this->value($event, 'RRULE'));
        self::assertSame('20260614T080000Z', $this->value($event, 'EXDATE'));
        self::assertSame('20260620T080000Z', $this->value($event, 'RDATE'));
        self::assertSame([], (new IcsValidator)->validate($serialized));

        $exception = $this->data([
            'starts_at' => CarbonImmutable::parse('2026-06-21 10:00:00', 'Europe/Berlin')->utc(),
            'ends_at' => CarbonImmutable::parse('2026-06-21 11:00:00', 'Europe/Berlin'),
            'series_uuid' => 'service-42',
            'recurrence_id' => '20260614T100000',
            'is_exception' => true,
        ]);
        $exceptionSerialized = $serializer->serializeEntry($exception);
        $exceptionEvent = $this->eventFrom($exceptionSerialized);
        self::assertSame('service-42@pfarrplaner', $this->value($exceptionEvent, 'UID'));
        self::assertSame('20260614T080000Z', $this->value($exceptionEvent, 'RECURRENCE-ID'));
    }

    public function test_all_day_series_uses_date_values_and_exceptions_omit_rrule(): void
    {
        $series = $this->data([
            'all_day' => true,
            'starts_at' => CarbonImmutable::parse('2026-06-07 00:00:00', 'Europe/Berlin')->utc(),
            'ends_at' => CarbonImmutable::parse('2026-06-08 00:00:00', 'Europe/Berlin')->utc(),
            'series_uuid' => 'service-77',
            'metadata' => [
                'rrule' => 'FREQ=WEEKLY;UNTIL=20260630T220000Z',
                'exdates' => ['20260614T000000'],
                'rdates' => ['2026-06-21T00:00:00+02:00'],
            ],
        ]);
        $serializer = app(ICalendarSerializer::class);
        $event = $this->eventFrom($serializer->serializeEntry($series));

        self::assertSame('FREQ=WEEKLY;UNTIL=20260630', $this->value($event, 'RRULE'));
        self::assertSame('20260614', $this->raw($event, 'EXDATE'));
        self::assertSame('DATE', $this->stringValue($this->property($event, 'EXDATE')['VALUE']));
        self::assertSame('20260621', $this->raw($event, 'RDATE'));
        self::assertSame('DATE', $this->stringValue($this->property($event, 'RDATE')['VALUE']));
        self::assertSame([], (new IcsValidator)->validate($serializer->serializeEntry($series)));

        $exception = $this->data([
            'all_day' => true,
            'starts_at' => CarbonImmutable::parse('2026-06-21 00:00:00', 'Europe/Berlin')->utc(),
            'ends_at' => CarbonImmutable::parse('2026-06-22 00:00:00', 'Europe/Berlin')->utc(),
            'series_uuid' => 'service-77',
            'recurrence_id' => '20260614T000000',
            'is_exception' => true,
            'metadata' => [
                'rrule' => 'FREQ=WEEKLY;COUNT=2',
                'exdates' => ['20260614T000000'],
            ],
        ]);
        $exceptionEvent = $this->eventFrom($serializer->serializeEntry($exception));
        self::assertSame([], $exceptionEvent->select('RRULE'));
        self::assertSame([], $exceptionEvent->select('EXDATE'));
        self::assertSame('20260614', $this->raw($exceptionEvent, 'RECURRENCE-ID'));
        self::assertSame('DATE', $this->stringValue($this->property($exceptionEvent, 'RECURRENCE-ID')['VALUE']));
    }

    public function test_service_projector_projects_series_metadata_and_exception_entries(): void
    {
        Storage::fake();
        Storage::put('liturgy/.json', '{}');
        foreach (range((int) date('Y') - 1, (int) date('Y') + 2) as $year) {
            Storage::put("liturgy/{$year}.json", '{}');
        }
        $service = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'rrule' => 'FREQ=WEEKLY;COUNT=4',
        ]);
        ServiceRecurrenceException::query()->create([
            'service_id' => $service->id,
            'original_starts_at' => CarbonImmutable::parse('2026-06-14 10:00:00', 'Europe/Berlin')->utc(),
            'kind' => ServiceRecurrenceException::KIND_CANCEL,
        ]);
        ServiceRecurrenceException::query()->create([
            'service_id' => $service->id,
            'original_starts_at' => CarbonImmutable::parse('2026-06-21 10:00:00', 'Europe/Berlin')->utc(),
            'kind' => ServiceRecurrenceException::KIND_MOVE,
            'starts_at' => CarbonImmutable::parse('2026-06-22 15:00:00', 'Europe/Berlin')->utc(),
            'ends_at' => CarbonImmutable::parse('2026-06-22 16:00:00', 'Europe/Berlin')->utc(),
        ]);

        $rows = CalendarEntry::query()->where('source_type', 'service')->orderBy('id')->get();
        self::assertCount(2, $rows);
        $entries = app(CalendarProjectionService::class)->projectSource('service', (string) $service->id);
        self::assertSame(0, $entries->inserted);
        self::assertSame(0, $entries->updated);
        self::assertSame(0, $entries->deleted);
        $main = $rows->first();
        $move = $rows->last();
        self::assertNotNull($main);
        self::assertNotNull($move);
        self::assertSame('service-'.$service->id, $main->series_uuid);
        self::assertSame('FREQ=WEEKLY;COUNT=4', $main->metadata['rrule'] ?? null);
        self::assertSame(['20260614T100000', '20260621T100000'], $main->metadata['exdates'] ?? null);
        self::assertTrue($move->is_exception);
        self::assertSame('20260621T100000', $move->recurrence_id);
        self::assertSame('service-'.$service->id, $move->series_uuid);
    }

    public function test_exdates_and_rdates_without_rrule_are_not_serialized(): void
    {
        $data = $this->data([
            'metadata' => [
                'exdates' => ['20260614T100000'],
                'rdates' => ['2026-06-20T10:00:00+02:00'],
            ],
        ]);
        $serialized = app(ICalendarSerializer::class)->serializeEntry($data);
        $event = $this->eventFrom($serialized);

        self::assertSame([], $event->select('RRULE'));
        self::assertSame([], $event->select('EXDATE'));
        self::assertSame([], $event->select('RDATE'));
        self::assertSame([], (new IcsValidator)->validate($serialized));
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
            'starts_at' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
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
