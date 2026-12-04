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

namespace Tests\Unit\Integrations\KonfiApp;

use App\Events\ServiceBeforeUpdate;
use App\Integrations\KonfiApp\KonfiAppIntegration;
use App\Integrations\KonfiApp\ServiceBeforeUpdateListener;
use App\Models\Places\City;
use App\Models\Service;
use Carbon\Carbon;
use Mockery;
use Mockery\Expectation;
use Mockery\MockInterface;
use Tests\TestCase;

class ServiceBeforeUpdateListenerUnitTest extends TestCase
{
    /** The listener forwards the requested event type and the updated date to the integration. */
    public function test_listener_passes_requested_konfi_app_type_and_updated_date_to_integration(): void
    {
        $city = City::factory()->create(['konfiapp_apikey' => 'demo-key']);
        $service = Service::factory()->create([
            'city_id' => $city->id,
            'date' => Carbon::parse('2026-07-20 08:00:00', 'UTC'),
            'konfiapp_event_type' => null,
            'konfiapp_event_qr' => null,
        ]);
        $newDate = Carbon::parse('2026-07-27 09:30:00', 'UTC');

        /** @var KonfiAppIntegration&MockInterface $integration */
        $integration = Mockery::mock(KonfiAppIntegration::class);
        $receivedService = null;
        $receivedChange = null;
        /** @var Expectation $expectation */
        $expectation = $integration->shouldReceive('handleServiceUpdate');
        $expectation->once();
        $expectation->withArgs(function (Service $passedService, mixed $requestedChange) use (&$receivedService, &$receivedChange) {
            $receivedService = $passedService;
            $receivedChange = $requestedChange;

            return true;
        });

        $listener = new class($integration) extends ServiceBeforeUpdateListener
        {
            public function __construct(private KonfiAppIntegration $integration) {}

            protected function isIntegrationActive(City $city): bool
            {
                return true;
            }

            protected function resolveIntegration(City $city): KonfiAppIntegration
            {
                return $this->integration;
            }
        };

        $listener->handle(new ServiceBeforeUpdate($service, [
            'konfiapp_event_type' => 17,
            'date' => $newDate,
        ]));

        $this->assertNotNull($receivedService);
        $this->assertTrue($receivedService->is($service));
        $this->assertSame(17, $receivedChange);
        /** @var Carbon $serviceDate */
        $serviceDate = $receivedService->date;
        $this->assertTrue($serviceDate->equalTo($newDate));
    }
}
