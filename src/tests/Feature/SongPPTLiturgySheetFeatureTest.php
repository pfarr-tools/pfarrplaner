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

use App\Helpers\StoragePath;
use App\Liturgy\LiturgySheets\SongPPTLiturgySheet;
use App\Models\Attachment;
use App\Models\Liturgy\Block;
use App\Models\Liturgy\Item;
use App\Models\People\User;
use App\Models\Sermon;
use App\Models\Service;
use App\Support\OpenXmlConformanceValidator;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpPresentation\PhpPresentation;
use Tests\TestCase;
use ZipArchive;

/**
 * Regression tests for configurable PowerPoint/ODP separator slides.
 */
class SongPPTLiturgySheetFeatureTest extends TestCase
{
    /**
     * Songs without an explicit verse selection still render on the song list slide.
     */
    public function test_song_list_exports_song_without_verse_selection(): void
    {
        $sheet = new class extends SongPPTLiturgySheet
        {
            /**
             * Render the song list using an in-memory presentation.
             *
             * @param  Service  $service  Service containing the test song.
             */
            public function renderSongListForTest(Service $service): void
            {
                $this->ppt = new PhpPresentation;
                $this->renderSongListSlide($this->ppt->getActiveSlide(), $service);
            }

            /**
             * Count the slides in the in-memory presentation.
             *
             * @return int Number of rendered slides.
             */
            public function presentationSlideCountForTest(): int
            {
                return count($this->ppt->getAllSlides());
            }
        };

        $service = Service::factory()->make();
        $item = new Item([
            'data_type' => 'song',
            'data' => ['song' => ['reference' => 'EG 1']],
        ]);
        $block = new Block;
        $block->setRelation('items', collect([$item]));
        $service->setRelation('liturgyBlocks', collect([$block]));

        $sheet->renderSongListForTest($service);

        $this->assertSame(1, $sheet->presentationSlideCountForTest());
    }

    /**
     * Exported PowerPoint packages use the image format detected from a source file without an extension.
     */
    public function test_ppt_export_normalizes_image_parts_without_source_extensions(): void
    {
        $sourcePath = tempnam(sys_get_temp_dir(), 'ppt-image-source-');
        $outputPath = tempnam(sys_get_temp_dir(), 'ppt-image-export-');
        file_put_contents(
            $sourcePath,
            base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAb/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABBQJ//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPwF//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPwF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQAGPwJ//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPyF//9oADAMBAAIAAwAAABAf/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPxB//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPxB//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxB//9oACAEBAAE/EB//2Q==', true)
        );
        $sheet = new class extends SongPPTLiturgySheet
        {
            /**
             * Create a PowerPoint containing one image with the supplied source path.
             *
             * @param  string  $sourcePath  Path to the source image.
             * @param  string  $outputPath  Destination path for the presentation archive.
             */
            public function exportImageForTest(string $sourcePath, string $outputPath): void
            {
                $this->ppt = new PhpPresentation;
                $this->ppt->getActiveSlide()->createDrawingShape()
                    ->setPath($sourcePath)
                    ->setWidth(1)
                    ->setHeight(1);
                $this->createPPTFile($outputPath);
            }
        };

        $sheet->exportImageForTest($sourcePath, $outputPath);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($outputPath));
        $mediaFiles = [];
        $relationshipFiles = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $path = $zip->getNameIndex($index);
            if (is_string($path) && str_starts_with($path, 'ppt/media/')) {
                $mediaFiles[] = $path;
            }
            if (is_string($path) && str_ends_with($path, '.rels')) {
                $relationships = $zip->getFromName($path);
                if (is_string($relationships)) {
                    $relationshipFiles[] = $relationships;
                }
            }
        }
        $contentTypes = $zip->getFromName('[Content_Types].xml');
        $zip->close();
        unlink($sourcePath);
        unlink($outputPath);

        $this->assertCount(1, $mediaFiles);
        $this->assertMatchesRegularExpression('#^ppt/media/[^/]+\.jpg$#', $mediaFiles[0]);
        $this->assertIsString($contentTypes);
        $this->assertStringNotContainsString('Extension=""', $contentTypes);
        $this->assertStringContainsString(basename($mediaFiles[0]), implode('', $relationshipFiles));
    }

    /**
     * Achtet der exportierte PPTX-Gate auf alle bekannten Reparaturauslöser.
     *
     * Der Prüfer deckt Bildendungen, Relationships, Content-Types,
     * XML-Wohlgeformtheit und Makro-Parts ab. Ein echter Öffnungstest in
     * Microsoft PowerPoint lässt sich nicht automatisieren; siehe
     * docs/superpowers/specs/2026-12-01-dokumentenvalidierung.md.
     */
    public function test_exported_pptx_has_no_powerpoint_repair_triggers(): void
    {
        $sourcePath = tempnam(sys_get_temp_dir(), 'ppt-repair-source-');
        $outputPath = tempnam(sys_get_temp_dir(), 'ppt-repair-export-').'.pptx';
        self::assertIsString($sourcePath);
        file_put_contents(
            $sourcePath,
            base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAb/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABBQJ//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPwF//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPyF//9oADAMBAAIAAwAAABAf/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPxB//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPxB//9oACAEBAAE/EB//2Q==', true)
        );
        $sheet = new class extends SongPPTLiturgySheet
        {
            /**
             * Erzeugt eine echte Präsentation mit Bild ohne Endung und fachlichem Text.
             *
             * @param  string  $sourcePath  Pfad des Bildes ohne Dateiendung.
             * @param  string  $outputPath  Zielpfad der PPTX-Datei.
             */
            public function exportForRepairGate(string $sourcePath, string $outputPath): void
            {
                $this->ppt = new PhpPresentation;
                $slide = $this->ppt->getActiveSlide();
                $slide->createDrawingShape()->setPath($sourcePath)->setWidth(1)->setHeight(1);
                $slide->createRichTextShape()->getActiveParagraph()->createTextRun(
                    'Erntedankgottesdienst – 06.12.2026, 18:00 Uhr, Stadtkirche Musterstadt'
                );
                $this->createPPTFile($outputPath);
            }
        };

        try {
            $sheet->exportForRepairGate($sourcePath, $outputPath);

            $errors = (new OpenXmlConformanceValidator)->validate(
                $outputPath,
                OpenXmlConformanceValidator::TYPE_PPTX
            );

            $this->assertSame([], $errors, implode("\n", $errors));
        } finally {
            if (is_file($sourcePath)) {
                unlink($sourcePath);
            }
            if (is_file($outputPath)) {
                unlink($outputPath);
            }
        }
    }

    /**
     * Macro-enabled exports keep the content types stream first so PowerPoint can resolve images.
     */
    public function test_exported_pptm_keeps_content_types_stream_first(): void
    {
        $sourcePath = tempnam(sys_get_temp_dir(), 'pptm-image-source-');
        $outputPath = tempnam(sys_get_temp_dir(), 'pptm-image-export-').'.pptm';
        self::assertIsString($sourcePath);
        file_put_contents(
            $sourcePath,
            base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAb/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABBQJ//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPwF//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPwF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQAGPwJ//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPyF//9oADAMBAAIAAwAAABAf/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPxB//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPxB//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxB//9oACAEBAAE/EB//2Q==', true)
        );
        $sheet = new class extends SongPPTLiturgySheet
        {
            /**
             * Erzeugt eine PPTM-Präsentation mit einem Bild ohne Dateiendung.
             *
             * @param  string  $sourcePath  Pfad des Bildes ohne Endung.
             * @param  string  $outputPath  Zielpfad der PPTM-Datei.
             */
            public function exportPptmForTest(string $sourcePath, string $outputPath): void
            {
                $this->ppt = new PhpPresentation;
                $this->ppt->getActiveSlide()->createDrawingShape()
                    ->setPath($sourcePath)->setWidth(1)->setHeight(1);
                $this->extension = 'pptm';
                $this->createPPTFile($outputPath);
            }
        };

        try {
            $sheet->exportPptmForTest($sourcePath, $outputPath);

            $errors = (new OpenXmlConformanceValidator)->validate($outputPath);
            $this->assertSame([], $errors, implode("\n", $errors));

            $zip = new ZipArchive;
            $this->assertTrue($zip->open($outputPath));
            try {
                $this->assertSame('[Content_Types].xml', $zip->getNameIndex(0));
                $this->assertNotFalse($zip->locateName('ppt/vbaProject.bin'));
            } finally {
                $zip->close();
            }
        } finally {
            if (is_file($sourcePath)) {
                unlink($sourcePath);
            }
            if (is_file($outputPath)) {
                unlink($outputPath);
            }
        }
    }

    /** ODP content keeps indentation from Psalm verse tabs. */
    public function test_odp_file_preserves_indented_verse_lines(): void
    {
        $sheet = new class extends SongPPTLiturgySheet
        {
            /**
             * @param  array<int, string>  $lines
             */
            public function exportOdpSlideForTest(array $lines, string $outputPath): void
            {
                $this->ppt = new PhpPresentation;
                $this->ppt->removeSlideByIndex(0);
                $this->setConfiguration(['outputFormat' => 'odp']);
                $this->slide($lines, 40);
                $this->createODPFile($outputPath);
            }
        };
        $tempFile = tempnam(sys_get_temp_dir(), 'psalm-odp-test-');

        $sheet->exportOdpSlideForTest(['First line', "\tIndented line"], $tempFile);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tempFile));
        $contentXml = $zip->getFromName('content.xml');
        $zip->close();
        unlink($tempFile);

        $this->assertIsString($contentXml);
        $this->assertStringContainsString("\u{00A0}\u{00A0}Indented line", $contentXml);
    }

    /** PPT and ODP event lists omit the automatic possible-baptism description. */
    public function test_ad_list_description_excludes_possible_baptism_label(): void
    {
        $sheet = new class extends SongPPTLiturgySheet
        {
            /**
             * @param  array{
             *         listFontSize: int,
             *         descriptionFontSize: int,
             *         locationFontSize: int,
             *         listWidth: int,
             *         listHeight: int,
             *         listOffsetX: int,
             *         listOffsetY: int,
             *         leftColumnWidthPixels: int,
             *         rightColumnOffsetX: int,
             *         rightColumnWidth: int,
             *         detailsInnerPaddingPx: int,
             *         maxTitleWidthPx: int,
             *         titleFontTtfPath: string,
             *         descriptionFontTtfPath: string,
             *         locationFontTtfPath: string,
             *         titleMarginBottom: int,
             *         descriptionMarginBottom: int,
             *         locationMarginBottom: int
             *     }  $layout
             * @return array<string, mixed>
             */
            public function eventListEntryLayoutForTest(object $event, array $layout): array
            {
                return $this->getEventListEntryLayout($event, $layout);
            }
        };
        $service = new class
        {
            public readonly string $locationTextWithCity;

            public function __construct()
            {
                $this->locationTextWithCity = 'Musterkirche, Musterstadt';
            }

            public function titleText(bool $short = true): string
            {
                return 'Gottesdienst';
            }
        };
        $eventDetails = new class
        {
            /**
             * @param  array<int, string>  $exclude
             */
            public function descriptionText(array $exclude = []): string
            {
                return in_array('baptism', $exclude, true)
                    ? 'mit Abendmahl'
                    : 'möglicher Taufgottesdienst; mit Abendmahl';
            }
        };
        $event = new class($service, $eventDetails)
        {
            public readonly object $service;

            public readonly object $event;

            public function __construct(object $service, object $event)
            {
                $this->service = $service;
                $this->event = $event;
            }

            public function getAdText(string $channel, string $default = ''): string
            {
                return $default;
            }
        };

        $entry = $sheet->eventListEntryLayoutForTest($event, [
            'listFontSize' => 20,
            'descriptionFontSize' => 18,
            'locationFontSize' => 11,
            'listWidth' => 950,
            'listHeight' => 500,
            'listOffsetX' => 10,
            'listOffsetY' => 80,
            'leftColumnWidthPixels' => 220,
            'rightColumnOffsetX' => 230,
            'rightColumnWidth' => 730,
            'detailsInnerPaddingPx' => 10,
            'maxTitleWidthPx' => 1000,
            'titleFontTtfPath' => resource_path('fonts/Sarabun-SemiBold.ttf'),
            'descriptionFontTtfPath' => resource_path('fonts/Sarabun-Regular.ttf'),
            'locationFontTtfPath' => resource_path('fonts/Sarabun-Light.ttf'),
            'titleMarginBottom' => 4,
            'descriptionMarginBottom' => 4,
            'locationMarginBottom' => 14,
        ]);

        $descriptionLines = $entry['descriptionLines'];
        $this->assertIsArray($descriptionLines);
        /** @var list<string> $descriptionLines */
        $this->assertSame('mit Abendmahl', implode(' ', $descriptionLines));
    }

    public function test_long_event_lists_are_split_across_multiple_slides(): void
    {
        $sheet = new class extends SongPPTLiturgySheet
        {
            /**
             * @param  Collection<int, mixed>  $events
             * @return list<Collection<int, mixed>>
             */
            public function paginateSlidesForTest(Collection $events): array
            {
                return $this->paginateEventListSlides($events);
            }

            /**
             * @param  array<int|string, array<int, Collection<int, mixed>>>  $pagesByDate
             * @param  iterable<string, mixed>  $highlightedEventsByDate
             * @return array<int|string, array<int, Collection<int, mixed>>>
             */
            public function suppressHighlightedOnlySlidesForTest(array $pagesByDate, iterable $highlightedEventsByDate): array
            {
                return $this->suppressHighlightedOnlyEventListSlides($pagesByDate, $highlightedEventsByDate);
            }
        };

        $sheet->setConfiguration([
            'fontSize' => 40,
        ]);

        $events = collect(range(1, 8))->map(function (int $index) {
            $service = new class
            {
                public readonly string $locationTextWithCity;

                public function __construct()
                {
                    $this->locationTextWithCity = 'Musterkirche, Musterstadt';
                }

                public function timeText(): string
                {
                    return '10:00';
                }

                /**
                 * @param  bool  $short
                 */
                public function titleText($short = true): string
                {
                    return 'Fallback-Titel';
                }
            };

            $eventMeta = new class
            {
                public readonly bool $is_allday;

                public function __construct()
                {
                    $this->is_allday = false;
                }

                public function descriptionText(): string
                {
                    return 'Eine ausführliche Veranstaltungsbeschreibung für den Folienumbruch';
                }
            };

            return new class($index, $service, $eventMeta)
            {
                public readonly object $service;

                public readonly object $event;

                private int $index;

                public function __construct(int $index, object $service, object $event)
                {
                    $this->index = $index;
                    $this->service = $service;
                    $this->event = $event;
                }

                public function getAdText(string $adChannelKey, string $defaultTo = ''): string
                {
                    return 'Sehr lange Veranstaltungsbeschreibung Nummer '.$this->index
                        .' mit vielen Zusatzworten fuer den Umbruch auf mehreren Zeilen'
                        .' und noch mehr Text fuer die Hoehenberechnung im Folienlayout';
                }
            };
        });

        /** @var Collection<int, mixed> $typedEvents */
        $typedEvents = $events;
        $pages = $sheet->paginateSlidesForTest($typedEvents);

        $this->assertGreaterThan(1, count($pages));
        $this->assertGreaterThan(0, $pages[0]->count());
        $this->assertSame(8, collect($pages)->sum(function (Collection $page) {
            return $page->count();
        }));
    }

    public function test_event_list_slides_containing_only_highlighted_events_are_suppressed(): void
    {
        $sheet = new class extends SongPPTLiturgySheet
        {
            /**
             * @param  array<int|string, array<int, Collection<int, mixed>>>  $pagesByDate
             * @param  iterable<string, mixed>  $highlightedEventsByDate
             * @return array<int|string, array<int, Collection<int, mixed>>>
             */
            public function suppressHighlightedOnlySlidesForTest(array $pagesByDate, iterable $highlightedEventsByDate): array
            {
                return $this->suppressHighlightedOnlyEventListSlides($pagesByDate, $highlightedEventsByDate);
            }
        };

        $highlightedEvent = $this->fakeAdEvent(1);
        $plainEvent = $this->fakeAdEvent(2);

        $pagesByDate = [
            '2026-05-24' => [
                collect([$highlightedEvent]),
                collect([$highlightedEvent, $plainEvent]),
            ],
        ];

        /** @var array<int|string, array<int, Collection<int, mixed>>> $typedPagesByDate */
        $typedPagesByDate = $pagesByDate;
        $filteredPages = $sheet->suppressHighlightedOnlySlidesForTest($typedPagesByDate, [
            '2026-05-24' => collect([$highlightedEvent]),
        ]);

        $this->assertCount(1, $filteredPages['2026-05-24']);
        $this->assertSame([1, 2], $filteredPages['2026-05-24'][0]->pluck('id')->all());
    }

    public function test_separator_slide_configuration_defaults_to_empty_slides(): void
    {
        $sheet = new SongPPTLiturgySheet;

        $this->assertSame('empty', $sheet->getConfiguration()['slideBetweenElements']);
    }

    public function test_separator_slide_configuration_accepts_all_modes(): void
    {
        $sheet = new class extends SongPPTLiturgySheet
        {
            public function separatorModeForTest(): string
            {
                return $this->getInterElementSlideMode();
            }
        };

        foreach (['none', 'empty', 'title'] as $mode) {
            $sheet->setConfiguration(['slideBetweenElements' => $mode]);

            $this->assertSame($mode, $sheet->separatorModeForTest());
        }
    }

    public function test_title_slide_data_uses_configured_text_and_service_attachment(): void
    {
        $sheet = new class extends SongPPTLiturgySheet
        {
            /**
             * @return array<string, mixed>
             */
            public function titleSlideDataForTest(Service $service): array
            {
                return $this->getTitleSlideData($service);
            }
        };

        $service = Service::factory()->make();
        $attachment = new Attachment([
            'file' => 'attachments/title-slide.jpg',
            'cut' => 'ppt-title-slide',
        ]);
        $attachment->id = 42;
        $service->setRelation('attachments', collect([$attachment]));
        $sheet->setConfiguration([
            'titleSlideTitle' => 'Gottesdienst am Sonntag',
            'titleSlideSubtitle' => 'Mit Prädikant Heinrich Lang',
            'titleSlideAttachmentId' => 42,
        ]);

        $this->assertSame([
            'title' => 'Gottesdienst am Sonntag',
            'subtitle' => 'Mit Prädikant Heinrich Lang',
            'image' => StoragePath::for('attachments/title-slide.jpg'),
        ], $sheet->titleSlideDataForTest($service));
    }

    /**
     * The sermon title and all pastors are used in the title slide defaults.
     */
    public function test_title_slide_data_uses_sermon_defaults_and_lists_all_pastors(): void
    {
        $sheet = new class extends SongPPTLiturgySheet
        {
            /**
             * @return array<string, mixed>
             */
            public function titleSlideDataForTest(Service $service): array
            {
                return $this->getTitleSlideData($service);
            }
        };

        $service = Service::factory()->make(['date' => '2026-11-08 10:30:00']);
        $service->setRelation('sermon', new Sermon([
            'title' => 'Hoffnung für alle',
            'reference' => 'Römer 15,13',
        ]));
        $service->setRelation('pastors', collect([
            new User(['first_name' => 'Anna', 'last_name' => 'Muster']),
            new User(['first_name' => 'Bernd', 'last_name' => 'Beispiel']),
            new User(['first_name' => 'Clara', 'last_name' => 'Test']),
        ]));
        $sheet->setConfiguration([
            'titleSlideTitle' => '',
            'titleSlideSubtitle' => '',
        ]);

        $this->assertSame([
            'title' => 'Hoffnung für alle',
            'subtitle' => 'mit Anna Muster, Bernd Beispiel und Clara Test zu Römer 15,13',
            'image' => null,
        ], $sheet->titleSlideDataForTest($service));
    }

    /**
     * The service weekday and date are used when no sermon title exists.
     */
    public function test_title_slide_data_uses_service_date_when_sermon_title_is_missing(): void
    {
        $sheet = new class extends SongPPTLiturgySheet
        {
            /**
             * @return array<string, mixed>
             */
            public function titleSlideDataForTest(Service $service): array
            {
                return $this->getTitleSlideData($service);
            }
        };

        $service = Service::factory()->make(['date' => '2026-11-08 10:30:00']);
        $service->setRelation('sermon', new Sermon([
            'title' => '',
            'reference' => 'Römer 15,13',
        ]));
        $service->setRelation('pastors', collect([
            new User(['first_name' => 'Anna', 'last_name' => 'Muster']),
        ]));
        $sheet->setConfiguration([
            'titleSlideTitle' => '',
            'titleSlideSubtitle' => '',
        ]);

        $this->assertSame([
            'title' => 'Gottesdienst am Sonntag, 08.11.2026',
            'subtitle' => 'mit Anna Muster',
            'image' => null,
        ], $sheet->titleSlideDataForTest($service));
    }

    public function test_title_slide_data_without_attachment_keeps_configured_text(): void
    {
        $sheet = new class extends SongPPTLiturgySheet
        {
            /**
             * @return array<string, mixed>
             */
            public function titleSlideDataForTest(Service $service): array
            {
                return $this->getTitleSlideData($service);
            }
        };

        $sheet->setConfiguration([
            'titleSlideTitle' => 'Gottesdienst',
            'titleSlideSubtitle' => 'Ohne Hintergrundbild',
        ]);

        $this->assertSame([
            'title' => 'Gottesdienst',
            'subtitle' => 'Ohne Hintergrundbild',
            'image' => null,
        ], $sheet->titleSlideDataForTest(Service::factory()->make()));
    }

    public function test_materialized_storage_path_uses_shared_framework_cache(): void
    {
        $path = 'attachments/title-slide.jpg';

        $this->assertSame(
            storage_path('framework/cache/'.sha1($path)),
            StoragePath::cachePath($path)
        );
    }

    protected function fakeAdEvent(int $id): object
    {
        $service = new class($id)
        {
            public readonly int $id;

            public readonly string $locationTextWithCity;

            public function __construct(int $id)
            {
                $this->id = $id;
                $this->locationTextWithCity = 'Musterkirche, Musterstadt';
            }

            public function timeText(): string
            {
                return '10:00';
            }

            /**
             * @param  bool  $short
             */
            public function titleText($short = true): string
            {
                return 'Fallback-Titel';
            }
        };

        $eventMeta = new class
        {
            public readonly bool $is_allday;

            public function __construct()
            {
                $this->is_allday = false;
            }
        };

        return new class($id, $service, $eventMeta)
        {
            public readonly int $id;

            public readonly object $service;

            public readonly object $event;

            public readonly Carbon $start;

            public function __construct(int $id, object $service, object $event)
            {
                $this->id = $id;
                $this->service = $service;
                $this->event = $event;
                $this->start = Carbon::parse('2026-05-24 10:00:00');
            }

            public function getAdText(string $adChannelKey, string $defaultTo = ''): string
            {
                return 'Veranstaltung '.$this->id;
            }
        };
    }
}
