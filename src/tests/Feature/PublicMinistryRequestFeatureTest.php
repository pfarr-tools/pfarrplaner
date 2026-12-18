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

use App\Mail\MinistryRequestFilled;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\MinistryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PublicMinistryRequestFeatureTest extends TestCase
{
    use RefreshDatabase;

    private City $city;

    private User $recipient;

    private User $sender;

    protected function setUp(): void
    {
        parent::setUp();

        $this->city = City::factory()->create(['name' => 'Mustergemeinde']);
        $this->recipient = User::factory()->create([
            'first_name' => 'Mara',
            'last_name' => 'Muster',
            'email' => 'mara@example.test',
        ]);
        $this->sender = User::factory()->create([
            'first_name' => 'Sven',
            'last_name' => 'Beispiel',
            'email' => 'sven@example.test',
        ]);
    }

    /** The generated signed request page submits its actual form action and stores only chosen services. */
    public function test_public_ministry_request_form_action_accepts_selected_services(): void
    {
        Mail::fake();
        $laterService = Service::factory()->create([
            'city_id' => $this->city->id,
            'date' => now()->addDays(20)->setTime(10, 0),
        ]);
        $earlierService = Service::factory()->create([
            'city_id' => $this->city->id,
            'date' => now()->addDays(10)->setTime(10, 0),
        ]);
        $signedServiceIds = $laterService->id.','.$earlierService->id;
        $showUrl = $this->signedUrl($signedServiceIds);

        $html = (string) $this->get($showUrl)
            ->assertOk()
            ->assertSee('Dienstanfrage für')
            ->assertSee('Mara Muster')
            ->assertSee('name="_token"', false)
            ->getContent();
        $action = $this->formActionFrom($html);

        $this->assertStringContainsString('/'.$signedServiceIds.'/', (string) parse_url($action, PHP_URL_PATH));

        $this->post($action, [
            'services' => [$laterService->id => '1'],
        ])->assertOk()->assertSee('Herzlichen Dank, Mara Muster!');

        $this->assertDatabaseHas('service_user', [
            'service_id' => $laterService->id,
            'user_id' => $this->recipient->id,
            'category' => 'P',
        ]);
        $this->assertDatabaseMissing('service_user', [
            'service_id' => $earlierService->id,
            'user_id' => $this->recipient->id,
        ]);
        $senderEmail = $this->sender->email;
        $this->assertIsString($senderEmail);
        Mail::assertQueued(MinistryRequestFilled::class, function (MinistryRequestFilled $mail) use ($senderEmail): bool {
            return $mail->hasTo($senderEmail);
        });

        $this->post($action, [
            'services' => [$laterService->id => '1'],
        ])->assertOk();

        $this->assertSame(1, DB::table('service_user')
            ->where('service_id', $laterService->id)
            ->where('user_id', $this->recipient->id)
            ->where('category', 'P')
            ->count());
    }

    /** Service IDs outside the signed list and non-array selections are ignored. */
    public function test_public_ministry_request_rejects_services_outside_signed_list(): void
    {
        $allowedService = Service::factory()->create(['city_id' => $this->city->id]);
        $foreignService = Service::factory()->create(['city_id' => $this->city->id]);
        $showUrl = $this->signedUrl((string) $allowedService->id);
        $action = $this->formActionFrom(
            (string) $this->get($showUrl)->assertOk()->getContent()
        );

        $this->post($action, [
            'services' => [$foreignService->id => '1'],
        ])->assertOk();

        $this->assertDatabaseMissing('service_user', [
            'service_id' => $foreignService->id,
            'user_id' => $this->recipient->id,
        ]);

        $this->post($action, ['services' => 'invalid'])->assertOk();
        $this->assertDatabaseMissing('service_user', [
            'service_id' => $allowedService->id,
            'user_id' => $this->recipient->id,
        ]);
    }

    /** Requests without a valid signature are rejected and do not mutate services. */
    public function test_public_ministry_request_requires_valid_signature(): void
    {
        $service = Service::factory()->create(['city_id' => $this->city->id]);

        $this->get(route('ministry.request', [
            'ministry' => 'P',
            'user' => $this->recipient->id,
            'services' => $service->id,
        ]))->assertUnauthorized();

        $this->post(route('ministry.request.fill', [
            'ministry' => 'P',
            'user' => $this->recipient->id,
            'services' => $service->id,
        ]), [
            'services' => [$service->id => '1'],
        ])->assertUnauthorized();

        $this->assertDatabaseMissing('service_user', [
            'service_id' => $service->id,
            'user_id' => $this->recipient->id,
        ]);
    }

    /** Signed unknown ministry keys return a controlled 404 response. */
    public function test_public_ministry_request_rejects_unknown_ministry(): void
    {
        $service = Service::factory()->create(['city_id' => $this->city->id]);
        $url = URL::signedRoute('ministry.request', [
            'ministry' => 'unbekannt',
            'user' => $this->recipient->id,
            'services' => $service->id,
        ]);

        $this->get($url)->assertNotFound();
        $this->assertArrayHasKey('P', MinistryService::all(true));
    }

    /**
     * Builds a signed public ministry request URL.
     *
     * @param  string  $serviceIds  Comma-separated service IDs in signed order.
     * @return string Signed request URL.
     */
    private function signedUrl(string $serviceIds): string
    {
        return URL::signedRoute('ministry.request', [
            'ministry' => 'P',
            'user' => $this->recipient->id,
            'services' => $serviceIds,
            'sender' => $this->sender->id,
        ]);
    }

    /**
     * Extracts the decoded form action from the rendered request page.
     *
     * @param  string  $html  Rendered response body.
     * @return string Decoded form action URL.
     */
    private function formActionFrom(string $html): string
    {
        preg_match('/action="([^"]+)"/', $html, $matches);

        return html_entity_decode($matches[1] ?? '', ENT_QUOTES | ENT_HTML5);
    }
}
