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

use App\Integrations\Youtube\Commands\UpdateYoutubeStream;
use App\Integrations\Youtube\YoutubeIntegration;
use App\Models\Places\City;
use App\Models\Service;
use Carbon\Carbon;
use Google\Service\YouTube\LiveBroadcast;
use Google\Service\YouTube\LiveBroadcastContentDetails;
use Google\Service\YouTube\LiveBroadcastListResponse;
use Google\Service\YouTube\Resource\LiveBroadcasts;
use Google_Service_YouTube;
use PHPUnit\Framework\MockObject\MockObject;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Covers YouTube stream updates, auto start/stop handling and status output.
 */
class UpdateYoutubeStreamUnitTest extends TestCase
{
    /**
     * A video without live-streaming details is not treated as an ended stream.
     */
    public function test_video_without_live_streaming_details_has_not_ended(): void
    {
        /** @var \Google_Service_YouTube_Video&MockObject $video */
        $video = $this->createMock(\Google_Service_YouTube_Video::class);
        $video->method('getLiveStreamingDetails')->willReturn(null);

        $method = new ReflectionMethod(UpdateYoutubeStream::class, 'videoHasEnded');
        $method->setAccessible(true);

        $this->assertFalse($method->invoke(new UpdateYoutubeStream, $video));
    }

    /**
     * The next service switches to the active stream key and enables auto start/stop when configured.
     */
    public function test_next_service_is_switched_to_active_key_and_auto_startstop_is_enabled(): void
    {
        $city = new City([
            'name' => 'Teststadt',
            'youtube_active_stream_id' => 'active-stream',
            'youtube_passive_stream_id' => 'passive-stream',
            'youtube_auto_startstop' => 1,
        ]);
        $service = new Service([
            'youtube_url' => 'https://youtu.be/video-id',
            'date' => Carbon::parse('2027-01-01 17:01:00', 'UTC'),
            'time' => '18:01',
        ]);
        $service->id = 10927;
        $service->setRelation('city', $city);

        $broadcast = $this->broadcastBoundTo('passive-stream');
        $liveBroadcasts = $this->liveBroadcastsMock($broadcast);
        $liveBroadcasts->expects($this->once())
            ->method('bind')
            ->with('broadcast-id', 'id,snippet,status', ['streamId' => 'active-stream']);
        $liveBroadcasts->expects($this->once())
            ->method('update')
            ->with('contentDetails', $broadcast);

        $command = new CapturingUpdateYoutubeStream;
        $result = $this->invokeSetBroadcastOptions(
            $command,
            $service,
            $this->integrationMock($liveBroadcasts),
            true
        );

        $this->assertSame([
            'found' => true,
            'streamKey' => 'switched',
            'boundStreamId' => 'passive-stream',
            'autoStartStop' => 'set',
        ], $result);

        $reportMethod = new ReflectionMethod(UpdateYoutubeStream::class, 'reportNextServiceResult');
        $reportMethod->setAccessible(true);
        $reportMethod->invoke($command, $result);

        $output = $command->collectedOutput();
        $this->assertStringContainsString('Stream key: active (switched from passive)', $output);
        $this->assertStringContainsString('Auto start/stop: enabled (set)', $output);
        $this->assertStringContainsString(
            'Confirmed: next service is active and auto start/stop is enabled.',
            $output
        );
    }

    /**
     * The next service is confirmed as active when auto start/stop is not configured.
     */
    public function test_next_service_confirmation_mentions_unconfigured_auto_startstop(): void
    {
        $command = new CapturingUpdateYoutubeStream;
        $reportMethod = new ReflectionMethod(UpdateYoutubeStream::class, 'reportNextServiceResult');
        $reportMethod->setAccessible(true);
        $reportMethod->invoke($command, [
            'found' => true,
            'streamKey' => 'already-set',
            'boundStreamId' => 'active-stream',
            'autoStartStop' => 'not-configured',
        ]);

        $output = $command->collectedOutput();
        $this->assertStringContainsString('Stream key: active (already set)', $output);
        $this->assertStringContainsString('Auto start/stop: not configured', $output);
        $this->assertStringContainsString(
            'Confirmed: next service is active. Auto start/stop is not configured.',
            $output
        );
    }

    /**
     * Create a broadcast bound to the given stream key without auto start/stop.
     */
    private function broadcastBoundTo(string $boundStreamId): LiveBroadcast
    {
        $contentDetails = new LiveBroadcastContentDetails;
        $contentDetails->setBoundStreamId($boundStreamId);
        $contentDetails->setEnableAutoStart(false);
        $contentDetails->setEnableAutoStop(false);

        $broadcast = new LiveBroadcast;
        $broadcast->setId('broadcast-id');
        $broadcast->setContentDetails($contentDetails);

        return $broadcast;
    }

    /**
     * Create a live broadcast resource mock returning the given broadcast.
     *
     * @param  LiveBroadcast  $broadcast  Broadcast returned by listLiveBroadcasts.
     * @return LiveBroadcasts&MockObject Mocked resource.
     */
    private function liveBroadcastsMock(LiveBroadcast $broadcast): LiveBroadcasts
    {
        $response = new LiveBroadcastListResponse;
        $response->setItems([$broadcast]);

        /** @var LiveBroadcasts&MockObject $liveBroadcasts */
        $liveBroadcasts = $this->getMockBuilder(LiveBroadcasts::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['listLiveBroadcasts', 'bind', 'update'])
            ->getMock();
        $liveBroadcasts->method('listLiveBroadcasts')->willReturn($response);

        return $liveBroadcasts;
    }

    /**
     * Create a YouTube integration mock exposing the given live broadcast resource.
     *
     * @param  LiveBroadcasts&MockObject  $liveBroadcasts  Broadcast resource mock.
     * @return YoutubeIntegration&MockObject Mocked integration.
     */
    private function integrationMock(LiveBroadcasts $liveBroadcasts): YoutubeIntegration
    {
        $google = $this->getMockBuilder(Google_Service_YouTube::class)
            ->disableOriginalConstructor()
            ->getMock();
        $google->liveBroadcasts = $liveBroadcasts;

        /** @var YoutubeIntegration&MockObject $integration */
        $integration = $this->getMockBuilder(YoutubeIntegration::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getYoutube'])
            ->getMock();
        $integration->method('getYoutube')->willReturn($google);

        return $integration;
    }

    /**
     * Invoke the private broadcast configuration method and return its result array.
     *
     * @param  UpdateYoutubeStream  $command  Command under test.
     * @param  Service  $service  Service whose broadcast is configured.
     * @param  YoutubeIntegration  $integration  Mocked YouTube integration.
     * @param  bool  $active  Whether the active stream key should be configured.
     * @return array{
     *     found: bool,
     *     streamKey: 'set'|'already-set'|'switched'|'left-alone'|null,
     *     boundStreamId: string|null,
     *     autoStartStop: 'set'|'already-set'|'not-configured'
     * } Result of the broadcast configuration.
     */
    private function invokeSetBroadcastOptions(
        UpdateYoutubeStream $command,
        Service $service,
        YoutubeIntegration $integration,
        bool $active,
    ): array {
        $method = new ReflectionMethod(UpdateYoutubeStream::class, 'setBroadcastOptions');
        $method->setAccessible(true);
        $result = $method->invoke($command, $service, $integration, $active);
        $this->assertIsArray($result);

        /** @var array{found: bool, streamKey: 'set'|'already-set'|'switched'|'left-alone'|null, boundStreamId: string|null, autoStartStop: 'set'|'already-set'|'not-configured'} $result */
        return $result;
    }
}

/**
 * Collects console output from the YouTube update command without writing or logging it.
 */
final class CapturingUpdateYoutubeStream extends UpdateYoutubeStream
{
    /** @var list<string> Collected output lines. */
    private array $lines = [];

    /**
     * Return all collected output lines joined by newlines.
     *
     * @return string Captured console output.
     */
    public function collectedOutput(): string
    {
        return implode("\n", $this->lines);
    }

    /**
     * Collect a message instead of writing it to the console and log.
     *
     * @param  string  $s  Message to collect.
     */
    protected function output(string $s): void
    {
        $this->lines[] = $s;
    }
}
