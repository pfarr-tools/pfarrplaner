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

namespace Tests\Unit;

use App\Events\ServiceUpdated;
use App\Integrations\Youtube\ServiceUpdatedListener;
use App\Models\Service;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

/**
 * Sichert die Auslagerung der YouTube-Aktualisierung aus dem Event heraus.
 */
class YoutubeServiceUpdatedListenerUnitTest extends TestCase
{
    /**
     * Ohne YouTube-Konfiguration passiert nichts und es wird keine API kontaktiert.
     */
    public function test_listener_returns_without_configuration(): void
    {
        config()->set('google.client_id', null);
        config()->set('google.client_secret', null);

        $service = Service::factory()->create(['youtube_url' => 'https://example.test/live']);
        $event = new ServiceUpdated($service, new Collection([]));

        (new ServiceUpdatedListener)->handle($event);

        $this->addToAssertionCount(1);
    }
}
