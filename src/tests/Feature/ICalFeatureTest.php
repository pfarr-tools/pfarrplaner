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
use App\CalendarLinks\AbstractCalendarLink;
use App\Models\Calendar\CalendarEntry;
use App\Models\People\User;
use App\Support\IcsValidator;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Tests\TestCase;

class ICalFeatureTest extends TestCase
{
    /**
     * @return void
     */
    public function test_ical_export_keeps_whitespace_for_folded_lines_starting_with_comma()
    {
        $entry = $this->calendarEntry([
            'description' => 'Sommerkonzert Orgel Plus Gitarre: Silvia Elvers, Orgel / Christian Gruber, Gitarre',
        ]);
        $calendarLink = new class($entry) extends AbstractCalendarLink
        {
            public function __construct(private readonly CalendarEntry $entry)
            {
                parent::__construct();
            }

            /**
             * @return Collection<int, CalendarEntry>
             */
            public function getEntries(Request $request, User $user): Collection
            {
                return new Collection([$this->entry]);
            }
        };

        $user = User::factory()->create();
        $ical = $calendarLink->export(Request::create('/ical/export', 'GET'), $user);

        $this->assertIsString($ical);
        $this->assertStringContainsString("\r\n ", $ical);
        $this->assertStringNotContainsString("\r\n, Gitarre)", $ical);
        $this->assertStringContainsString('Gitarre', $ical);
    }

    /**
     * Ein echter ICS-Export besteht die Zeitzonen- und Strukturvalidierung.
     */
    public function test_generated_ical_export_passes_ics_validator(): void
    {
        $entry = $this->calendarEntry([
            'title' => 'Erntedankgottesdienst',
            'description' => 'Erntedankgottesdienst mit Abendmahl in der Stadtkirche Musterstadt und anschließendem Kirchenkaffee im Gemeindehaus',
            'location' => 'Stadtkirche, Musterstadt',
        ]);
        $calendarLink = new class($entry) extends AbstractCalendarLink
        {
            public function __construct(private readonly CalendarEntry $entry)
            {
                parent::__construct();
            }

            /**
             * @return Collection<int, CalendarEntry>
             */
            public function getEntries(Request $request, User $user): Collection
            {
                return new Collection([$this->entry]);
            }
        };

        $user = User::factory()->create();
        $ical = $calendarLink->export(Request::create('/ical/export', 'GET'), $user);

        $this->assertIsString($ical);
        $this->assertStringContainsString('DTSTART:20261206T170000Z', $ical);
        $this->assertStringContainsString('DTEND:20261206T180000Z', $ical);
        $this->assertSame([], (new IcsValidator)->validate($ical));
    }

    /**
     * Ensure iCalendar content lines are not indented by Blade formatting.
     *
     * @return void
     */
    public function test_ical_templates_keep_content_lines_at_column_zero()
    {
        $templates = [
            'resources/views/baptisms/appointment/ical.blade.php',
            'resources/views/funerals/appointment/ical.blade.php',
        ];

        foreach ($templates as $template) {
            $contents = file_get_contents(base_path($template));

            $this->assertIsString($contents);
            $this->assertStringNotContainsString('fochrrmat', $contents);
            $this->assertDoesNotMatchRegularExpression(
                '/^[ \t]+(?:BEGIN|END):(?:VCALENDAR|VEVENT)|^[ \t]+(?:UID|LOCATION|SUMMARY|DESCRIPTION|CLASS|DTSTART|DTEND|DTSTAMP)(?:;[^:]*)?:/m',
                $contents,
                $template.' contains indented iCalendar content lines.'
            );
        }
    }

    /**
     * Erstellt einen flüchtigen Kalendereintrag für Serialisierungstests.
     *
     * @param  array<string, mixed>  $overrides  Abweichende Felder.
     */
    private function calendarEntry(array $overrides = []): CalendarEntry
    {
        $entry = new CalendarEntry;
        $entry->uuid = 'test-entry';
        $entry->applyData(CalendarEntryData::fromArray(array_merge([
            'source_type' => 'service',
            'source_id' => '9947',
            'source_key' => '',
            'type' => 'service',
            'title' => 'GD',
            'description' => '',
            'location' => 'Stadtkirche',
            'starts_at' => CarbonImmutable::parse('2026-12-06 18:00:00', 'Europe/Berlin')->utc(),
            'ends_at' => CarbonImmutable::parse('2026-12-06 19:00:00', 'Europe/Berlin')->utc(),
            'all_day' => false,
            'timezone' => 'Europe/Berlin',
            'status' => CalendarEntryStatus::CONFIRMED,
            'busy' => true,
            'visibility' => CalendarEntryVisibility::PUBLIC,
            'categories' => ['Gottesdienst'],
        ], $overrides)));

        return $entry;
    }
}
