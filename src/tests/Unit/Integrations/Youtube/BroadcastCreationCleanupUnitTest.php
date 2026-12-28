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

use App\Models\Service;
use App\Models\Streaming\Broadcast;
use Carbon\Carbon;
use Google_Service_YouTube;
use Google_Service_YouTube_Resource_LiveBroadcasts;
use Google_Service_YouTube_Resource_Videos;
use Google_Service_YouTube_Video;
use ReflectionClass;
use Tests\TestCase;

/**
 * Verifies cleanup when YouTube broadcast creation only partially succeeds.
 */
class BroadcastCreationCleanupUnitTest extends TestCase
{
    /**
     * Delete the inserted broadcast when updating its video metadata fails.
     */
    public function test_it_deletes_the_broadcast_when_video_update_fails(): void
    {
        $youtube = $this->createMock(Google_Service_YouTube::class);
        $videos = $this->getMockBuilder(Google_Service_YouTube_Resource_Videos::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['update'])
            ->getMock();
        $liveBroadcasts = $this->getMockBuilder(Google_Service_YouTube_Resource_LiveBroadcasts::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['delete'])
            ->getMock();
        $video = new Google_Service_YouTube_Video;
        $originalException = new \RuntimeException('YouTube video update failed');

        $videos->expects($this->once())
            ->method('update')
            ->with('snippet,status', $video)
            ->willThrowException($originalException);
        $liveBroadcasts->expects($this->once())
            ->method('delete')
            ->with('broadcast-id');
        $youtube->videos = $videos;
        $youtube->liveBroadcasts = $liveBroadcasts;

        $broadcast = (new ReflectionClass(Broadcast::class))->newInstanceWithoutConstructor();
        $broadcast->setYoutube($youtube);

        try {
            $this->invokeVideoUpdate($broadcast, $video, 'broadcast-id');
            $this->fail('The original YouTube API error should be rethrown.');
        } catch (\RuntimeException $exception) {
            $this->assertSame($originalException, $exception);
        }
    }

    /**
     * A service in the past is scheduled just ahead of the current time.
     */
    public function test_past_service_is_rescheduled_to_the_near_future(): void
    {
        $this->travelTo(Carbon::parse('2026-12-27 20:10:40', 'UTC'));
        $service = new Service(['date' => '2026-12-27 17:00:00']);

        $this->assertSame('2026-12-27T20:11:40.000Z', $this->scheduledStartTimeForCreate($service));
    }

    /**
     * A future service keeps its scheduled start time converted to UTC.
     */
    public function test_future_service_keeps_its_scheduled_start_time(): void
    {
        $this->travelTo(Carbon::parse('2026-12-27 10:00:00', 'UTC'));
        $service = new Service(['date' => '2027-01-03 17:00:00']);

        $this->assertSame('2027-01-03T17:00:00.000Z', $this->scheduledStartTimeForCreate($service));
    }

    /**
     * The stored service date supplies the broadcast start time even without the legacy time column.
     */
    public function test_broadcast_start_time_does_not_require_legacy_time_column(): void
    {
        $service = new Service(['date' => '2027-01-03 17:00:00']);

        $this->assertSame('2027-01-03T17:00:00.000Z', $service->videoTimeString);
    }

    /**
     * Invoke the internal post-insert video update used by broadcast creation.
     */
    private function invokeVideoUpdate(Broadcast $broadcast, Google_Service_YouTube_Video $video, string $broadcastId): void
    {
        $method = (new ReflectionClass(Broadcast::class))->getMethod('updateBroadcastVideo');
        $method->invoke($broadcast, $video, $broadcastId);
    }

    /**
     * Invoke the internal scheduled start time calculation used by broadcast creation.
     */
    private function scheduledStartTimeForCreate(Service $service): string
    {
        $broadcast = (new ReflectionClass(Broadcast::class))->newInstanceWithoutConstructor();
        $method = (new ReflectionClass(Broadcast::class))->getMethod('scheduledStartTimeForCreate');

        $result = $method->invoke($broadcast, $service);
        $this->assertIsString($result);

        return $result;
    }
}
