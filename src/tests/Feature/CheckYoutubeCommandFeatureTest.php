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

use App\Integrations\Youtube\Commands\CheckYoutube;
use App\Integrations\Youtube\YoutubeIntegration;
use App\Models\Places\City;
use App\Models\Service;
use Carbon\Carbon;
use Google\Service\YouTube\Channel;
use Google\Service\YouTube\ChannelListResponse;
use Google\Service\YouTube\ChannelSnippet;
use Google\Service\YouTube\LiveBroadcast;
use Google\Service\YouTube\LiveBroadcastContentDetails;
use Google\Service\YouTube\LiveBroadcastListResponse;
use Google\Service\YouTube\LiveBroadcastStatus;
use Google\Service\YouTube\Resource\Channels;
use Google\Service\YouTube\Resource\LiveBroadcasts;
use Google_Service_YouTube;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/**
 * Verifies the non-destructive YouTube configuration check command.
 */
class CheckYoutubeCommandFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Configure the global Google OAuth credentials for command checks.
     */
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'google.client_id' => 'test-client-id',
            'google.client_secret' => 'test-client-secret',
        ]);
    }

    /**
     * A correctly configured city passes all checks and prints a clear confirmation.
     */
    public function test_configured_city_passes_all_checks(): void
    {
        $city = $this->createConfiguredCity();
        $this->createUpcomingService($city);
        [$integration] = $this->integrationMock('active-stream', true, true);

        [$exitCode, $output] = $this->runCommand(null, $integration);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('City: Streamstadt (ID: '.$city->id.')', $output);
        $this->assertStringContainsString('[OK] Refresh token: present', $output);
        $this->assertStringContainsString('[OK] Token refresh: valid', $output);
        $this->assertStringContainsString(
            '[OK] YouTube API: connection works (Streamkanal, channel-id)',
            $output
        );
        $this->assertStringContainsString(
            '[OK] Active broadcasts: exactly one broadcast bound to active stream key (broadcast-id)',
            $output
        );
        $this->assertStringContainsString('[OK] Stream key: active', $output);
        $this->assertStringContainsString('[OK] Auto start/stop: enabled', $output);
        $this->assertStringContainsString('Result: OK', $output);
        $this->assertStringContainsString(
            'Summary: 1 cities checked, 1 passed, 0 with warnings, 0 failed.',
            $output
        );
    }

    /**
     * A passive stream key and missing auto start/stop settings are reported as failures.
     */
    public function test_wrong_stream_key_and_missing_auto_startstop_fail(): void
    {
        $city = $this->createConfiguredCity();
        $this->createUpcomingService($city);
        [$integration] = $this->integrationMock('passive-stream', false, false);

        [$exitCode, $output] = $this->runCommand(null, $integration);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString(
            '[FAIL] Active broadcasts: no incomplete broadcast bound to active stream key',
            $output
        );
        $this->assertStringContainsString(
            '[FAIL] Stream key: bound to passive key instead of active',
            $output
        );
        $this->assertStringContainsString(
            '[FAIL] Auto start/stop: expected enabled, found start=disabled, stop=disabled',
            $output
        );
        $this->assertStringContainsString('Result: FAIL (3 problems)', $output);
        $this->assertStringContainsString(
            'Summary: 1 cities checked, 0 passed, 0 with warnings, 1 failed.',
            $output
        );
    }

    /**
     * Multiple incomplete broadcasts bound to the active stream key fail the check.
     */
    public function test_multiple_active_broadcasts_fail(): void
    {
        $city = $this->createConfiguredCity();
        $this->createUpcomingService($city);
        $extraActive = $this->createBroadcast('extra-active', 'active-stream', 'ready');
        $completedActive = $this->createBroadcast('completed-active', 'active-stream', 'complete');
        [$integration] = $this->integrationMock(
            'active-stream',
            true,
            true,
            [$extraActive, $completedActive]
        );

        [$exitCode, $output] = $this->runCommand(null, $integration);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString(
            '[FAIL] Active broadcasts: 2 broadcasts bound to active stream key (broadcast-id, extra-active)',
            $output
        );
        $this->assertStringContainsString('Result: FAIL (1 problem)', $output);
    }

    /**
     * A missing refresh token stops authentication and skips connection checks.
     */
    public function test_missing_refresh_token_fails_without_api_access(): void
    {
        $city = $this->createConfiguredCity(['google_refresh_token' => '']);
        $this->createUpcomingService($city);

        [$exitCode, $output] = $this->runCommand(null, null);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('[FAIL] Refresh token: missing', $output);
        $this->assertStringContainsString('[SKIP] Skipped because authentication failed.', $output);
        $this->assertStringContainsString('Result: FAIL (1 problem)', $output);
    }

    /**
     * Passing a city ID checks only that city.
     */
    public function test_optional_city_id_limits_check_to_requested_city(): void
    {
        $checkedCity = $this->createConfiguredCity(['name' => 'Geprüfte Stadt']);
        $this->createUpcomingService($checkedCity);
        $otherCity = $this->createConfiguredCity([
            'name' => 'Andere Stadt',
            'google_refresh_token' => '',
        ]);
        $this->createUpcomingService($otherCity);
        [$integration] = $this->integrationMock('active-stream', true, true);

        [$exitCode, $output] = $this->runCommand($checkedCity->id, $integration);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('City: Geprüfte Stadt', $output);
        $this->assertStringNotContainsString('Andere Stadt', $output);
        $this->assertStringContainsString('Summary: 1 cities checked', $output);
    }

    /**
     * Create a city with all YouTube fields configured by default.
     *
     * @param  array<string, mixed>  $attributes  Attribute overrides.
     * @return City Created city.
     */
    private function createConfiguredCity(array $attributes = []): City
    {
        return City::factory()->create(array_merge([
            'name' => 'Streamstadt',
            'google_access_token' => 'access-token',
            'google_refresh_token' => 'refresh-token',
            'youtube_channel_url' => 'https://www.youtube.com/channel/channel-id',
            'youtube_active_stream_id' => 'active-stream',
            'youtube_passive_stream_id' => 'passive-stream',
            'youtube_auto_startstop' => 1,
        ], $attributes));
    }

    /**
     * Create an upcoming service with a linked YouTube broadcast.
     *
     * @param  City  $city  City owning the service.
     * @return Service Created service.
     */
    private function createUpcomingService(City $city): Service
    {
        return Service::factory()->create([
            'city_id' => $city->id,
            'date' => Carbon::now('UTC')->addDay()->setTime(10, 0),
            'youtube_url' => 'https://youtu.be/video-id',
        ]);
    }

    /**
     * Create a live broadcast test item bound to a stream key.
     *
     * @param  string  $id  Broadcast ID.
     * @param  string  $streamId  Bound stream key.
     * @param  'complete'|'created'|'lifeCycleStatusUnspecified'|'live'|'liveStarting'|'ready'|'revoked'|'testing'|'testStarting'  $lifecycleStatus  YouTube lifecycle status.
     * @return LiveBroadcast Created broadcast item.
     */
    private function createBroadcast(
        string $id,
        string $streamId,
        string $lifecycleStatus,
    ): LiveBroadcast {
        $contentDetails = new LiveBroadcastContentDetails;
        $contentDetails->setBoundStreamId($streamId);
        $status = new LiveBroadcastStatus;
        $status->setLifeCycleStatus($lifecycleStatus);
        $broadcast = new LiveBroadcast;
        $broadcast->setId($id);
        $broadcast->setContentDetails($contentDetails);
        $broadcast->setStatus($status);

        return $broadcast;
    }

    /**
     * Build an authenticated integration double with mocked channel and broadcast APIs.
     *
     * @param  string  $boundStreamId  Stream key bound to the next broadcast.
     * @param  bool  $autoStart  Whether the broadcast has auto start enabled.
     * @param  bool  $autoStop  Whether the broadcast has auto stop enabled.
     * @param  list<LiveBroadcast>  $additionalChannelBroadcasts  Extra broadcasts returned by the channel listing.
     * @return array{YoutubeIntegration} Test integration double.
     */
    private function integrationMock(
        string $boundStreamId,
        bool $autoStart,
        bool $autoStop,
        array $additionalChannelBroadcasts = [],
    ): array {
        $channelSnippet = new ChannelSnippet;
        $channelSnippet->setTitle('Streamkanal');
        $channel = new Channel;
        $channel->setId('channel-id');
        $channel->setSnippet($channelSnippet);
        $channelResponse = new ChannelListResponse;
        $channelResponse->setItems([$channel]);

        /** @var Channels&MockObject $channels */
        $channels = $this->getMockBuilder(Channels::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['listChannels'])
            ->getMock();
        $channels->expects($this->once())
            ->method('listChannels')
            ->with('id,snippet', ['mine' => true])
            ->willReturn($channelResponse);

        $contentDetails = new LiveBroadcastContentDetails;
        $contentDetails->setBoundStreamId($boundStreamId);
        $contentDetails->setEnableAutoStart($autoStart);
        $contentDetails->setEnableAutoStop($autoStop);
        $status = new LiveBroadcastStatus;
        $status->setLifeCycleStatus('ready');
        $broadcast = new LiveBroadcast;
        $broadcast->setId('broadcast-id');
        $broadcast->setContentDetails($contentDetails);
        $broadcast->setStatus($status);
        $broadcastResponse = new LiveBroadcastListResponse;
        $broadcastResponse->setItems([$broadcast]);

        $channelBroadcastsResponse = new LiveBroadcastListResponse;
        $channelBroadcastsResponse->setItems(
            array_merge([$broadcast], $additionalChannelBroadcasts)
        );

        /** @var LiveBroadcasts&MockObject $liveBroadcasts */
        $liveBroadcasts = $this->getMockBuilder(LiveBroadcasts::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['listLiveBroadcasts'])
            ->getMock();
        $liveBroadcasts->expects($this->exactly(2))
            ->method('listLiveBroadcasts')
            ->willReturnCallback(
                static function (string $part, array $params) use (
                    $broadcastResponse,
                    $channelBroadcastsResponse
                ): LiveBroadcastListResponse {
                    return ($params['mine'] ?? false) === true
                        ? $channelBroadcastsResponse
                        : $broadcastResponse;
                }
            );

        $google = $this->getMockBuilder(Google_Service_YouTube::class)
            ->disableOriginalConstructor()
            ->getMock();
        $google->channels = $channels;
        $google->liveBroadcasts = $liveBroadcasts;

        /** @var YoutubeIntegration&MockObject $integration */
        $integration = $this->getMockBuilder(YoutubeIntegration::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getYoutube'])
            ->getMock();
        $integration->method('getYoutube')->willReturn($google);

        return [$integration];
    }

    /**
     * Run the check command with a test double and captured console output.
     *
     * @param  int|null  $cityId  Optional city ID argument.
     * @param  YoutubeIntegration|null  $integration  Integration double returned by authentication.
     * @return array{int, string} Exit code and captured output.
     */
    private function runCommand(?int $cityId, ?YoutubeIntegration $integration): array
    {
        $command = new TestableCheckYoutube($integration);
        $command->setLaravel($this->app);

        $input = new ArrayInput($cityId === null ? [] : ['city' => (string) $cityId]);
        $output = new BufferedOutput;
        $exitCode = $command->run($input, $output);

        return [$exitCode, $output->fetch()];
    }
}

/**
 * Exposes an injectable YouTube integration for testing the check command.
 */
final class TestableCheckYoutube extends CheckYoutube
{
    /**
     * @param  YoutubeIntegration|null  $integration  Integration returned instead of authenticating online.
     */
    public function __construct(private readonly ?YoutubeIntegration $integration)
    {
        parent::__construct();
    }

    /**
     * Return the injected integration instead of contacting Google.
     *
     * @param  City  $city  City whose credentials would normally be used.
     * @return YoutubeIntegration Injected integration double.
     */
    protected function integrationForCity(City $city): YoutubeIntegration
    {
        if ($this->integration === null) {
            throw new \RuntimeException('No integration configured for test.');
        }

        return $this->integration;
    }
}
