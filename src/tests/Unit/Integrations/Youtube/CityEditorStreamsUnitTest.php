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

namespace Tests\Unit\Integrations\Youtube;

use App\Http\Controllers\CityController;
use App\Integrations\Youtube\YoutubeIntegration;
use App\Models\Places\City;
use PHPUnit\Framework\MockObject\MockObject;
use Tests\TestCase;

/**
 * Covers YouTube stream key loading for the city editor.
 */
class CityEditorStreamsUnitTest extends TestCase
{
    /**
     * Configured cities with a refresh token receive their YouTube stream keys.
     */
    public function test_streams_are_loaded_for_configured_city_with_refresh_token(): void
    {
        $this->configureGoogleIntegration();
        $city = new City;
        $city->google_refresh_token = 'refresh-token';
        $integration = $this->integrationMock();
        $integration->expects($this->once())
            ->method('getAllStreams')
            ->willReturn(['stream-1' => 'Hauptkamera']);
        $controller = new TestableCityController($integration);

        $this->assertSame(
            ['streams' => ['stream-1' => 'Hauptkamera'], 'failed' => false],
            $controller->exposeStreamsResult($city)
        );
    }

    /**
     * Cities without a refresh token do not contact YouTube.
     */
    public function test_streams_are_empty_without_refresh_token(): void
    {
        $this->configureGoogleIntegration();
        $city = new City;
        $city->google_refresh_token = '';
        $integration = $this->integrationMock();
        $integration->expects($this->never())->method('getAllStreams');
        $controller = new TestableCityController($integration);

        $this->assertSame(
            ['streams' => [], 'failed' => false],
            $controller->exposeStreamsResult($city)
        );
    }

    /**
     * API failures are reported as an empty list with failure flag.
     */
    public function test_streams_are_empty_and_flagged_when_lookup_fails(): void
    {
        $this->configureGoogleIntegration();
        $city = new City;
        $city->google_refresh_token = 'refresh-token';
        $integration = $this->integrationMock();
        $integration->expects($this->once())
            ->method('getAllStreams')
            ->willThrowException(new \RuntimeException('invalid_grant'));
        $controller = new TestableCityController($integration);

        $this->assertSame(
            ['streams' => [], 'failed' => true],
            $controller->exposeStreamsResult($city)
        );
    }

    /**
     * A missing city yields an empty stream list without a failure flag.
     */
    public function test_streams_are_empty_for_missing_city(): void
    {
        $this->configureGoogleIntegration();
        $controller = new TestableCityController($this->integrationMock());

        $this->assertSame(
            ['streams' => [], 'failed' => false],
            $controller->exposeStreamsResult(null)
        );
    }

    /**
     * Enable the Google integration configuration for the test.
     */
    private function configureGoogleIntegration(): void
    {
        config([
            'google.client_id' => 'test-client-id',
            'google.client_secret' => 'test-client-secret',
        ]);
    }

    /**
     * Create a YouTube integration mock for stream lookups.
     *
     * @return YoutubeIntegration&MockObject Mocked YouTube integration.
     */
    private function integrationMock(): YoutubeIntegration
    {
        /** @var YoutubeIntegration&MockObject $mock */
        $mock = $this->getMockBuilder(YoutubeIntegration::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getAllStreams'])
            ->getMock();

        return $mock;
    }
}

/**
 * Exposes protected city editor stream loading for unit tests.
 */
final class TestableCityController extends CityController
{
    /**
     * @param  YoutubeIntegration  $integration  YouTube integration double.
     */
    public function __construct(private readonly YoutubeIntegration $integration)
    {
        // The parent constructor registers HTTP middleware and is not needed here.
    }

    /**
     * Load stream keys and failure state for the given city.
     *
     * @param  City|null  $city  City under test.
     * @return array{streams: array<string, string>, failed: bool} Loaded streams and failure flag.
     */
    public function exposeStreamsResult(?City $city): array
    {
        return $this->loadYoutubeStreams($city);
    }

    /**
     * Return the injected YouTube integration double.
     *
     * @param  City  $city  City whose credentials would be used.
     * @return YoutubeIntegration Injected integration double.
     */
    protected function youtubeIntegrationForCity(City $city): YoutubeIntegration
    {
        return $this->integration;
    }
}
