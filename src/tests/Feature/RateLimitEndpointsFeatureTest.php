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
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Prüft die konfigurierbaren Grenzwerte der allgemeinen Anti-Automatisierung.
 *
 * Jeder Test beginnt mit leeren Zählern, damit die Grenzwerte unabhängig von
 * anderen Anfragen derselben IP geprüft werden können.
 */
final class RateLimitEndpointsFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** @var string[] Kategorien, die vor jedem Test zurückgesetzt werden. */
    private const CATEGORIES = ['login', 'offering', 'registration', 'api_read', 'api_write'];

    /** Setzt die Zähler aller geprüften Kategorien zurück. */
    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::CATEGORIES as $category) {
            RateLimiter::clear($category.'|127.0.0.1');
        }
    }

    /** Schreibende API-Anfragen erhalten genau ab dem dritten Versuch HTTP 429. */
    public function test_api_write_limit_returns_429_at_the_configured_boundary(): void
    {
        config(['auth.anti_automation.limits.api_write.attempts' => 2]);
        $user = User::factory()->create();

        $this->actingAs($user, 'api')->postJson(route('api.psalms.store'), [])->assertUnprocessable();
        $this->actingAs($user, 'api')->postJson(route('api.psalms.store'), [])->assertUnprocessable();

        $this->actingAs($user, 'api')->postJson(route('api.psalms.store'), [])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonStructure(['message']);
    }

    /** Lesende API-Anfragen werden unabhängig von schreibenden gezählt. */
    public function test_api_read_limit_is_separate_from_api_write_limit(): void
    {
        config([
            'auth.anti_automation.limits.api_read.attempts' => 1,
            'auth.anti_automation.limits.api_write.attempts' => 5,
        ]);
        $user = User::factory()->create();
        $user->cities()->attach(City::factory()->create()->id);

        $this->actingAs($user, 'api')->getJson(route('api.cities.index'))->assertOk();
        $this->actingAs($user, 'api')->getJson(route('api.cities.index'))->assertTooManyRequests();
        $this->actingAs($user, 'api')->postJson(route('api.psalms.store'), [])->assertUnprocessable();
    }

    /** Der öffentliche Health-Check bleibt ohne Ratenlimit erreichbar. */
    public function test_health_endpoint_is_excluded_from_the_api_limit(): void
    {
        config(['auth.anti_automation.limits.api_read.attempts' => 1]);

        $this->getJson(route('api.health'))->assertOk();
        $this->getJson(route('api.health'))->assertOk();
    }

    /** Die signierte Opfererfassung antwortet nach dem konfigurierten Limit mit 429. */
    public function test_offering_limit_returns_429_at_the_configured_boundary(): void
    {
        config(['auth.anti_automation.limits.offering.attempts' => 1]);
        $city = City::factory()->create();
        $url = URL::signedRoute('offerings.public', ['city' => $city->id]);

        $this->get($url)->assertOk();
        $this->get($url)->assertTooManyRequests()->assertHeader('Retry-After');
    }

    /**
     * Die Anmeldemaske wird unabhängig von der Opfererfassung begrenzt.
     *
     * Gäste werden von der Anmeldemaske zur Anmeldung weitergeleitet; diese
     * erste Anfrage durchläuft die Grenzwertprüfung und zählt als Versuch. Erst
     * die folgende Anfrage wird mit HTTP 429 abgelehnt.
     */
    public function test_registration_limit_returns_429_at_the_configured_boundary(): void
    {
        config(['auth.anti_automation.limits.registration.attempts' => 1]);
        $service = Service::factory()->create();
        $url = route('seatfinder', ['service' => $service->slug]);

        $this->get($url)->assertRedirect();
        $this->get($url)->assertTooManyRequests();
    }

    /** Die Anmeldeseite erhält ein eigenes, konfigurierbares Limit. */
    public function test_login_limit_returns_429_at_the_configured_boundary(): void
    {
        config(['auth.anti_automation.limits.login.attempts' => 1]);

        $this->get(route('login'))->assertOk();
        $this->get(route('login'))->assertTooManyRequests();
    }

    /** Ein Wert unter eins deaktiviert eine Kategorie, ohne andere zu beeinflussen. */
    public function test_zero_attempts_disable_a_category_without_disabling_others(): void
    {
        config([
            'auth.anti_automation.limits.api_write.attempts' => 0,
            'auth.anti_automation.limits.offering.attempts' => 1,
        ]);
        $user = User::factory()->create();
        $city = City::factory()->create();

        for ($request = 0; $request < 3; $request++) {
            $this->actingAs($user, 'api')->postJson(route('api.psalms.store'), [])->assertUnprocessable();
        }

        $url = URL::signedRoute('offerings.public', ['city' => $city->id]);
        $this->get($url)->assertOk();
        $this->get($url)->assertTooManyRequests();
    }
}
