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

use App\Actions\Service\UpdateService as UpdateServiceAction;
use App\Actions\Service\UpdateServiceData;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Publication;
use App\Models\Service;
use App\Models\Tag;
use App\Publications\PublicationStatus;
use App\Services\ServicePublicationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Prüft die HTTP-unabhängige Gottesdienst-Aktualisierung für Web und API.
 */
class ServiceUpdateActionFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** @var City Gemeinde der Testdaten. */
    private City $city;

    /** @var User Berechtigter Benutzer für die Gemeinde. */
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        foreach (range((int) date('Y') - 2, (int) date('Y') + 2) as $year) {
            Storage::put("liturgy/{$year}.json", '{}');
        }
        Storage::put('liturgy/.json', '{}');
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['gd-bearbeiten', 'gd-allgemein-bearbeiten'] as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $this->city = City::factory()->createOne();
        $this->user = User::factory()->createOne();
        $this->user->givePermissionTo(['gd-bearbeiten', 'gd-allgemein-bearbeiten']);
        $this->user->writableCities()->attach($this->city->id);
    }

    public function test_action_updates_attributes_and_relations_without_http_context(): void
    {
        $service = Service::factory()->createOne(['city_id' => $this->city->id]);
        $tag = Tag::factory()->createOne();
        $participant = User::factory()->createOne();

        $result = app(UpdateServiceAction::class)->update(
            $this->user,
            $service,
            UpdateServiceData::fromArray(
                ['description' => 'Neue Beschreibung'],
                [
                    'participants' => ['P' => [(string) $participant->id]],
                    'tags' => [$tag->id],
                ],
            ),
        );

        self::assertSame('Neue Beschreibung', $result->service->description);
        self::assertTrue($result->changed);
        self::assertSame([$tag->id], $result->service->tags()->pluck('tags.id')->all());
        self::assertTrue($result->service->participants()->whereKey($participant->id)->exists());
    }

    public function test_action_rejects_unauthorized_actor_without_changes(): void
    {
        $service = Service::factory()->createOne(['city_id' => $this->city->id, 'description' => 'Alt']);
        $stranger = User::factory()->createOne();

        try {
            app(UpdateServiceAction::class)->update(
                $stranger,
                $service,
                UpdateServiceData::fromArray(['description' => 'Unbefugt']),
            );
            self::fail('Unbefugte Aktualisierung wurde nicht abgelehnt.');
        } catch (AuthorizationException) {
            $fresh = $service->fresh();
            self::assertNotNull($fresh);
            self::assertSame('Alt', $fresh->description);
        }
    }

    public function test_web_and_api_update_produce_identical_domain_state(): void
    {
        $webService = Service::factory()->createOne(['city_id' => $this->city->id]);
        $apiService = Service::factory()->createOne(['city_id' => $this->city->id]);
        $tag = Tag::factory()->createOne();

        $this->actingAs($this->user)
            ->patch(route('service.update', $webService->slug), [
                'description' => 'Gleicher Stand',
                'tags' => [$tag->id],
            ])
            ->assertRedirect();

        $this->actingAs($this->user, 'api')
            ->patchJson(route('api.service.update', $apiService), [
                'description' => 'Gleicher Stand',
                'tags' => [$tag->id],
            ])
            ->assertOk();

        $webService->refresh();
        $apiService->refresh();
        self::assertSame($webService->description, $apiService->description);
        self::assertSame(
            $webService->tags()->pluck('tags.id')->all(),
            $apiService->tags()->pluck('tags.id')->all(),
        );
        self::assertNotSame('', $webService->slug);
    }

    public function test_service_update_refreshes_publication_snapshot(): void
    {
        $service = Service::factory()->createOne(['city_id' => $this->city->id, 'title' => 'Alter Titel']);
        app(ServicePublicationService::class)->sync($service, $this->user, [
            'story' => ['offset' => 1, 'ad_text' => ''],
        ]);
        $first = Publication::query()->sole();
        self::assertSame('Alter Titel', $first->payload['title'] ?? null);

        app(UpdateServiceAction::class)->update(
            $this->user,
            $service->refresh(),
            UpdateServiceData::fromArray(['title' => 'Neuer Titel']),
        );

        $publications = Publication::query()->orderBy('id')->get();
        self::assertCount(2, $publications);
        $old = $publications->first();
        $new = $publications->last();
        self::assertNotNull($old);
        self::assertNotNull($new);
        self::assertSame(PublicationStatus::WITHDRAWN, $old->status);
        self::assertSame(PublicationStatus::PENDING, $new->status);
        self::assertSame('Neuer Titel', $new->payload['title'] ?? null);
    }
}
