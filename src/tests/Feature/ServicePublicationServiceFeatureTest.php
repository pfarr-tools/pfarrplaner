<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <christoph@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace Tests\Feature;

use App\Actions\Service\DeleteService as DeleteServiceAction;
use App\Models\Ads\AdChannel;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Publication;
use App\Models\Service;
use App\Publications\PublicationStatus;
use App\Services\RoleService;
use App\Services\ServicePublicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prüft die ausgelagerte Synchronisation von Werbekonfigurationen.
 */
class ServicePublicationServiceFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Prüft Anlegen, Ersetzen und Entfernen über den Publikationsdienst.
     */
    public function test_ad_configs_are_synchronized_and_delegated(): void
    {
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $city = City::factory()->create();
        $channel = AdChannel::factory()->create(['city_id' => $city->id, 'slug' => 'testkanal', 'name' => 'Testkanal']);
        $service = Service::factory()->create(['city_id' => $city->id]);
        $service->refresh();
        $publication = app(ServicePublicationService::class);

        $publication->sync($service, $user, [
            (string) $channel->slug => ['offset' => 2, 'ad_text' => 'Hinweis auf das Fest'],
        ]);
        $config = $service->AdConfigs()->where('slug', 'testkanal')->first();
        self::assertNotNull($config);
        self::assertSame(2, $config->offset);
        self::assertSame('Hinweis auf das Fest', $config->ad_text);

        $service->refresh();
        $publication->sync($service, $user, [
            (string) $channel->slug => ['offset' => 0, 'ad_text' => ''],
        ]);
        self::assertSame(0, $service->AdConfigs()->where('slug', 'testkanal')->count());

        $service->refresh();
        $service->syncAdConfigsFromData($user, [
            (string) $channel->slug => ['offset' => 1, 'ad_text' => 'Delegiert'],
        ]);
        self::assertSame('Delegiert', $service->AdConfigs()->where('slug', 'testkanal')->first()?->ad_text);
        self::assertSame(0, Publication::query()->count());
    }

    public function test_supported_channel_creates_publication_and_withdraws_on_removal(): void
    {
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $city = City::factory()->create();
        $service = Service::factory()->create(['city_id' => $city->id, 'title' => 'Gottesdienst']);
        $publication = app(ServicePublicationService::class);

        $publication->sync($service, $user, [
            'story' => ['offset' => 2, 'ad_text' => 'Story-Hinweis'],
        ]);
        $created = Publication::query()->sole();
        self::assertSame('ad_config', $created->source_type);
        self::assertSame('story', $created->channel);
        self::assertSame(PublicationStatus::PENDING, $created->status);
        self::assertSame('Story-Hinweis', $created->payload['body'] ?? null);

        $service->refresh();
        $publication->sync($service, $user, [
            'story' => ['offset' => 0, 'ad_text' => ''],
        ]);
        self::assertSame(PublicationStatus::WITHDRAWN, $created->fresh()?->status);
    }

    public function test_deleting_service_withdraws_publications(): void
    {
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $city = City::factory()->create();
        $service = Service::factory()->create(['city_id' => $city->id]);
        app(ServicePublicationService::class)->sync($service, $user, [
            'story' => ['offset' => 2, 'ad_text' => 'Story-Hinweis'],
        ]);
        $created = Publication::query()->sole();

        app(DeleteServiceAction::class)->delete($user, $service->refresh());

        self::assertSame(PublicationStatus::WITHDRAWN, $created->fresh()?->status);
    }
}
