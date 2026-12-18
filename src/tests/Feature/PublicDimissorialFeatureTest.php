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

use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Rites\Baptism;
use App\Models\Rites\Funeral;
use App\Models\Rites\Wedding;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PublicDimissorialFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected City $city;

    protected Service $service;

    protected User $pastor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->city = City::factory()->create(['name' => 'Mustergemeinde']);
        $this->pastor = User::factory()->create([
            'first_name' => 'Martina',
            'last_name' => 'Muster',
            'email' => 'martina.muster@example.test',
        ]);
        $this->pastor->cities()->attach($this->city->id, ['permission' => 'w']);
        $this->pastor->homeCities()->attach($this->city->id);

        $this->service = Service::factory()->create([
            'city_id' => $this->city->id,
            'date' => now()->addDays(14),
            'time' => '10:00:00',
            'description' => 'Familiengottesdienst',
        ]);
        $this->service->participants()->attach($this->pastor->id, ['category' => 'P']);
    }

    /** A signed baptism link can be opened and the dimissorial can be granted. */
    public function test_public_baptism_dimissorial_can_be_shown_and_granted(): void
    {
        $baptism = Baptism::factory()->create([
            'service_id' => $this->service->id,
            'city_id' => $this->city->id,
            'candidate_name' => 'Mika Mustermann',
            'candidate_address' => 'Musterweg 5',
            'candidate_zip' => '70173',
            'candidate_city' => 'Musterstadt',
            'candidate_email' => 'familie@example.test',
            'candidate_phone' => '',
            'first_contact_with' => $this->pastor->fullName(),
            'needs_dimissorial' => 1,
        ]);

        $this->get($baptism->dimissorialUrl)
            ->assertOk()
            ->assertSee('Mika Mustermann')
            ->assertSee('Dimissoriale erteilen')
            ->assertSee('name="_token"', false);

        $this->post($this->formActionFor($baptism->dimissorialUrl))
            ->assertOk()
            ->assertSee('Herzlichen Dank!');

        $freshBaptism = $baptism->fresh();
        $this->assertNotNull($freshBaptism);
        $this->assertNotNull($freshBaptism->dimissorial_received);
    }

    /** The generated funeral link and its browser form grant the dimissorial. */
    public function test_public_funeral_dimissorial_can_be_shown_and_granted(): void
    {
        $funeral = Funeral::factory()->create([
            'service_id' => $this->service->id,
            'buried_name' => 'Erika Beispiel',
            'needs_dimissorial' => 1,
        ]);

        $this->get($funeral->dimissorialUrl)
            ->assertOk()
            ->assertSee('Erika Beispiel')
            ->assertSee('Dimissoriale erteilen');

        $this->post($this->formActionFor($funeral->dimissorialUrl))
            ->assertOk()
            ->assertSee('Herzlichen Dank!');

        $freshFuneral = $funeral->fresh();
        $this->assertNotNull($freshFuneral);
        $this->assertNotNull($freshFuneral->dimissorial_received);
    }

    /** Both spouses of a wedding have independent generated links and grant actions. */
    public function test_public_wedding_dimissorial_links_grant_each_spouse_independently(): void
    {
        $wedding = Wedding::factory()->create([
            'service_id' => $this->service->id,
            'spouse1_name' => 'Alex Beispiel',
            'spouse2_name' => 'Robin Beispiel',
            'spouse1_needs_dimissorial' => 1,
            'spouse2_needs_dimissorial' => 1,
            'processed' => 0,
        ]);

        $spouse1Url = $wedding->spouse1DimissorialUrl;
        $spouse2Url = $wedding->spouse2DimissorialUrl;

        $this->assertStringContainsString('spouse=1', $spouse1Url);
        $this->assertStringContainsString('spouse=2', $spouse2Url);

        $this->get($spouse1Url)
            ->assertOk()
            ->assertSee('Alex Beispiel')
            ->assertSee('Robin Beispiel');
        $this->post($this->formActionFor($spouse1Url))
            ->assertOk()
            ->assertSee('Herzlichen Dank!');

        $freshWedding = $wedding->fresh();
        $this->assertNotNull($freshWedding);
        $this->assertNotNull($freshWedding->spouse1_dimissorial_received);
        $this->assertNull($freshWedding->spouse2_dimissorial_received);

        $this->post($this->formActionFor($spouse2Url))
            ->assertOk()
            ->assertSee('Herzlichen Dank!');

        $freshWedding = $wedding->fresh();
        $this->assertNotNull($freshWedding);
        $this->assertNotNull($freshWedding->spouse2_dimissorial_received);
    }

    /** Missing service data does not break showing or granting a baptism request. */
    public function test_public_baptism_dimissorial_without_service_can_be_granted(): void
    {
        $baptism = Baptism::factory()->create([
            'service_id' => null,
            'city_id' => $this->city->id,
            'candidate_name' => 'Mika ohne Termin',
            'needs_dimissorial' => 1,
        ]);

        $this->get($baptism->dimissorialUrl)
            ->assertOk()
            ->assertSee('Mika ohne Termin');

        $this->post($this->formActionFor($baptism->dimissorialUrl))
            ->assertOk()
            ->assertSee('Herzlichen Dank!');

        $freshBaptism = $baptism->fresh();
        $this->assertNotNull($freshBaptism);
        $this->assertNotNull($freshBaptism->dimissorial_received);
    }

    /** An already granted public wedding link reports the state without asking for another grant. */
    public function test_public_wedding_dimissorial_shows_already_granted_state_for_signed_spouse(): void
    {
        $wedding = Wedding::factory()->create([
            'service_id' => $this->service->id,
            'spouse1_name' => 'Alex Beispiel',
            'spouse2_name' => 'Robin Beispiel',
            'spouse1_needs_dimissorial' => 1,
            'spouse1_dimissorial_received' => now(),
            'processed' => 0,
        ]);

        $response = $this->get(URL::signedRoute('dimissorial.show', [
            'type' => 'trauung',
            'id' => $wedding->id,
            'spouse' => 1,
        ]));

        $response->assertOk()
            ->assertSee('Sie haben bereits ein Dimissoriale')
            ->assertDontSee('Wenn Sie das Dimissoriale hiermit erteilen wollen');
    }

    /** Repeating a grant request does not overwrite the original confirmation timestamp. */
    public function test_repeated_grant_does_not_change_received_timestamp(): void
    {
        $baptism = Baptism::factory()->create([
            'city_id' => $this->city->id,
            'needs_dimissorial' => 1,
        ]);
        $url = $baptism->dimissorialUrl;
        $action = $this->formActionFor($url);

        $this->post($action)
            ->assertOk()
            ->assertSee('Herzlichen Dank!');
        $firstReceived = $baptism->fresh()?->dimissorial_received;
        $this->assertNotNull($firstReceived);

        $this->travel(5)->minutes();
        $this->post($action)
            ->assertOk()
            ->assertSee('Herzlichen Dank!');

        $freshBaptism = $baptism->fresh();
        $this->assertNotNull($freshBaptism);
        $this->assertEquals($firstReceived, $freshBaptism->dimissorial_received);

        $this->get($url)
            ->assertOk()
            ->assertSee('Sie haben bereits ein Dimissoriale');
    }

    /** Tampered query parameters and signatures are rejected. */
    public function test_tampered_dimissorial_parameters_are_rejected(): void
    {
        $wedding = Wedding::factory()->create([
            'service_id' => $this->service->id,
            'spouse1_needs_dimissorial' => 1,
            'spouse2_needs_dimissorial' => 1,
            'processed' => 0,
        ]);
        $url = $wedding->spouse1DimissorialUrl;
        $tampered = str_replace('spouse=1', 'spouse=2', $url);
        $missingSignature = strtok($url, '?');

        $this->get($tampered)->assertUnauthorized();
        $this->post($tampered)->assertUnauthorized();
        $this->get((string) $missingSignature)->assertUnauthorized();
        $this->post((string) $missingSignature)->assertUnauthorized();

        $this->get(URL::signedRoute('dimissorial.show', [
            'type' => 'trauung',
            'id' => $wedding->id,
            'spouse' => 3,
        ]))->assertNotFound();
        $this->get(URL::signedRoute('dimissorial.show', [
            'type' => 'trauung',
            'id' => $wedding->id,
        ]))->assertNotFound();
        $this->get(URL::signedRoute('dimissorial.show', [
            'type' => 'taufe',
            'id' => 999999,
        ]))->assertNotFound();
        $this->get(URL::signedRoute('dimissorial.show', [
            'type' => 'unbekannt',
            'id' => $wedding->id,
        ]))->assertNotFound();

        $freshWedding = $wedding->fresh();
        $this->assertNotNull($freshWedding);
        $this->assertNull($freshWedding->spouse1_dimissorial_received);
        $this->assertNull($freshWedding->spouse2_dimissorial_received);
    }

    /** Signed links work when generated and opened through HTTPS behind a trusted proxy. */
    public function test_dimissorial_link_works_with_https_behind_trusted_proxy(): void
    {
        config()->set('app.url', 'https://pfarrplaner.example');
        $baptism = Baptism::factory()->create([
            'city_id' => $this->city->id,
            'needs_dimissorial' => 1,
        ]);
        Route::get('/_test/dimissorial-link', fn (): string => $baptism->dimissorialUrl);

        $server = [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_HOST' => 'pfarrplaner.example',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'pfarrplaner.example',
            'HTTP_X_FORWARDED_PORT' => '443',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.10',
        ];

        $url = (string) $this->withServerVariables($server)
            ->get('http://pfarrplaner.example/_test/dimissorial-link')
            ->assertOk()
            ->getContent();
        $this->assertStringStartsWith('https://pfarrplaner.example/dimissoriale/taufe/', $url);

        $path = parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);
        $this->assertIsString($path);
        $this->assertIsString($query);

        $this->withServerVariables($server)
            ->get('http://pfarrplaner.example'.$path.'?'.$query)
            ->assertOk()
            ->assertSee('Dimissoriale erteilen');
    }

    /**
     * Extracts the form action from a rendered public dimissorial page.
     *
     * @param  string  $showUrl  Signed show URL generated by the application.
     * @return string Absolute form action URL.
     */
    private function formActionFor(string $showUrl): string
    {
        $html = (string) $this->get($showUrl)->assertOk()->getContent();
        preg_match('/action="([^"]+)"/', $html, $matches);
        $action = html_entity_decode($matches[1] ?? '', ENT_QUOTES | ENT_HTML5);

        $this->assertNotSame('', $action);

        return $action;
    }
}
