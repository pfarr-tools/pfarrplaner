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

use App\Models\Places\City;
use App\Models\Rites\Baptism;
use App\Models\Rites\Funeral;
use App\Models\Rites\Wedding;
use App\Models\Service;
use App\Services\ServicePresentationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prüft die delegierte Text- und Ortsformatierung von Gottesdiensten.
 */
class ServicePresentationServiceFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Prüft Titel, Beschreibung, Ort und Uhrzeit inklusive Delegation über das Modell.
     */
    public function test_text_and_location_formatting_is_consistent(): void
    {
        $city = City::factory()->create();
        $service = Service::factory()->create([
            'city_id' => $city->id,
            'date' => Carbon::parse('2026-06-07 07:30:00', 'UTC'),
            'title' => 'Gottesdienst',
            'description' => 'Mit anschließendem Kirchenkaffee',
            'baptism' => true,
            'eucharist' => true,
            'needs_reservations' => true,
            'registration_online_end' => Carbon::parse('2026-06-06 16:00:00', 'UTC'),
        ]);
        $presentation = app(ServicePresentationService::class);

        self::assertSame('Gottesdienst', $presentation->titleText($service));
        self::assertStringContainsString('möglicher Taufgottesdienst', $presentation->descriptionText($service));
        self::assertStringContainsString('mit Abendmahl', $presentation->descriptionText($service));
        self::assertStringContainsString('Anmeldung nötig bis 06.06.2026, 18:00 Uhr', $presentation->descriptionText($service));
        self::assertSame('9:30 Uhr', $presentation->timeText($service));
        self::assertSame('09:30', $presentation->timeText($service, false, ':', false, false, true));
        self::assertSame($presentation->titleText($service), $service->titleText(false));
        self::assertSame($presentation->descriptionText($service), $service->descriptionText());
        self::assertSame($presentation->timeText($service), $service->timeText());
    }

    /**
     * Prüft Kasualien-Texte und Sonderorte.
     */
    public function test_rite_and_special_location_texts_are_preserved(): void
    {
        $service = Service::factory()->create([
            'date' => Carbon::parse('2026-06-07 10:00:00', 'Europe/Berlin'),
            'title' => null,
            'special_location' => 'Kapelle am See',
        ]);
        Wedding::factory()->create([
            'service_id' => $service->id,
            'appointment' => '07.06.2026 10:00',
            'spouse1_name' => 'Anna Beispiel',
            'spouse2_name' => 'Berta Muster',
            'spouse1_birth_name' => 'Alt',
            'spouse2_birth_name' => null,
        ]);
        Funeral::factory()->create([
            'service_id' => $service->id,
            'appointment' => '08.06.2026 14:00',
            'buried_name' => 'Carla Test',
            'type' => 'Urnenbeisetzung',
        ]);
        Baptism::factory()->create([
            'service_id' => $service->id,
            'appointment' => '07.06.2026 10:00',
            'candidate_name' => 'Dora Täufling',
        ]);
        $service = $service->fresh();
        self::assertNotNull($service);
        $presentation = app(ServicePresentationService::class);

        self::assertSame('Kapelle am See', $presentation->locationText($service));
        self::assertSame('Kapelle am See', $presentation->locationTextWithCity($service));
        self::assertStringContainsString('Trauung von Anna Beispiel (Alt) und Berta Muster', $presentation->weddingsText($service));
        self::assertStringContainsString('Urnenbeisetzung von Carla Test', $presentation->funeralsText($service));
        self::assertStringContainsString('Dora Täufling', $presentation->baptismsText($service));
        self::assertStringContainsString('1 Taufe', $presentation->baptismsText($service, true, true));
        self::assertStringContainsString('Trauung von', $presentation->titleText($service));
        self::assertStringContainsString('Urnenbeisetzung von', $presentation->titleText($service));
    }
}
