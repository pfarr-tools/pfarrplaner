<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <christoph@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace Tests\Feature;

use App\Models\Places\City;
use App\Models\Rites\Funeral;
use App\Models\Rites\Wedding;
use App\Models\Service;
use App\Services\ServiceOfferingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prüft die ausgelagerte Kollekten- und Opferlogik.
 */
class ServiceOfferingServiceFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Prüft allgemeine Gemeinde-Standardwerte, Überschreiben und Delegation.
     */
    public function test_city_defaults_and_explicit_values_are_preserved(): void
    {
        $city = City::factory()->create([
            'default_offering_goal' => 'Gemeindearbeit',
            'default_offering_description' => 'Allgemeine Kollekte',
            'default_offering_url' => 'https://example.test/offerings',
        ]);
        $service = Service::factory()->create([
            'city_id' => $city->id,
            'offering_goal' => '',
            'offering_description' => '',
            'offering_type' => 'eO',
            'offerings_url' => '',
        ]);
        $service->refresh();
        $offering = app(ServiceOfferingService::class);

        self::assertSame('Gemeindearbeit', $offering->offeringGoal($service));
        self::assertSame('Allgemeine Kollekte', $offering->offeringDescription($service));
        self::assertSame('Gemeindearbeit (eO)', $offering->offeringText($service));
        self::assertSame('https://example.test/offerings', $offering->offeringsUrl($service));
        self::assertSame($offering->offeringGoal($service), $service->offeringGoal());
        self::assertSame($offering->offeringDescription($service), $service->offeringDescription());
        self::assertSame($offering->offeringText($service), $service->offeringText());
        self::assertSame('https://example.test/offerings', $service->offeringsUrl);

        $offering->setDefaultValues($service);
        self::assertSame('Gemeindearbeit', $service->offering_goal);
        self::assertSame('Allgemeine Kollekte', $service->offering_description);
        $service->save();
        $service->refresh();

        $service->update(['offering_goal' => 'Eigener Zweck', 'offering_description' => 'Eigene Beschreibung', 'offerings_url' => 'https://example.test/own']);
        self::assertSame('Eigener Zweck', $offering->offeringGoal($service));
        self::assertSame('Eigene Beschreibung', $offering->offeringDescription($service));
        self::assertSame('https://example.test/own', $offering->offeringsUrl($service));
    }

    /**
     * Prüft die besonderen Standardwerte für Trauerfeiern und Trauungen.
     */
    public function test_rite_specific_city_defaults_are_preserved(): void
    {
        $city = City::factory()->create([
            'default_offering_goal' => 'Gemeindearbeit',
            'default_offering_description' => 'Allgemein',
            'default_funeral_offering_goal' => 'Trauerarbeit',
            'default_funeral_offering_description' => 'Für Trauernde',
            'default_wedding_offering_goal' => 'Familienarbeit',
            'default_wedding_offering_description' => 'Für Familien',
        ]);
        $funeralService = Service::factory()->create(['city_id' => $city->id, 'offering_goal' => '', 'offering_description' => '']);
        Funeral::factory()->create(['service_id' => $funeralService->id]);
        $funeralService->refresh();

        $weddingService = Service::factory()->create(['city_id' => $city->id, 'offering_goal' => '', 'offering_description' => '']);
        Wedding::factory()->create(['service_id' => $weddingService->id]);
        $weddingService->refresh();

        $offering = app(ServiceOfferingService::class);
        self::assertSame('Trauerarbeit', $offering->offeringGoal($funeralService));
        self::assertSame('Für Trauernde', $offering->offeringDescription($funeralService));
        self::assertSame('Familienarbeit', $offering->offeringGoal($weddingService));
        self::assertSame('Für Familien', $offering->offeringDescription($weddingService));
    }
}
