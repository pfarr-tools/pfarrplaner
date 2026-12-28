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

use App\Models\Places\City;
use App\Models\Streaming\Broadcast;
use Tests\TestCase;

/**
 * Verifies that broadcast lookups tolerate missing or invalid YouTube credentials.
 */
class BroadcastLookupFailureUnitTest extends TestCase
{
    /**
     * Active broadcast lookups return an empty list when the city has no refresh token.
     */
    public function test_active_lookup_returns_empty_list_without_refresh_token(): void
    {
        $city = $this->cityWithoutRefreshToken();

        $this->assertSame([], Broadcast::getActive($city));
    }

    /**
     * Inactive broadcast lookups return an empty list when the city has no refresh token.
     */
    public function test_inactive_lookup_returns_empty_list_without_refresh_token(): void
    {
        $city = $this->cityWithoutRefreshToken();

        $this->assertSame([], Broadcast::getInactive($city));
    }

    /**
     * Build a configured city with an active stream but without Google refresh token.
     */
    private function cityWithoutRefreshToken(): City
    {
        config([
            'google.client_id' => 'test-client-id',
            'google.client_secret' => 'test-client-secret',
        ]);
        $city = new City;
        $city->youtube_active_stream_id = 'active-stream';
        $city->google_refresh_token = '';

        return $city;
    }
}
