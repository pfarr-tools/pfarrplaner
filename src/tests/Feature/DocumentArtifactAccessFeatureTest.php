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

use App\Http\Middleware\ForceDomain;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\DocumentArtifactService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Prüft Berechtigungen und Integritätsschutz für Artefakt-Downloads.
 */
class DocumentArtifactAccessFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Isoliert Request-Pipeline und Speicher.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ForceDomain::class);
        Storage::fake();
    }

    public function test_guest_is_redirected_to_login_and_creator_can_download_artifact(): void
    {
        $user = User::factory()->createOne();
        $artifact = app(DocumentArtifactService::class)->store(
            'Inhalt',
            'note',
            'text/plain',
            [],
            null,
            null,
            $user->id,
        );

        $this->get(route('documents.artifacts.download', ['artifact' => $artifact]))
            ->assertRedirect(route('login'));

        $response = $this->actingAs($user)
            ->get(route('documents.artifacts.download', ['artifact' => $artifact]));
        $response->assertOk();
        self::assertStringStartsWith('text/plain', (string) $response->headers->get('Content-Type'));
        self::assertStringContainsString($artifact->uuid, (string) $response->headers->get('Content-Disposition'));
        self::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $response->assertSee('Inhalt');
    }

    public function test_city_members_can_download_but_foreign_users_are_denied(): void
    {
        $city = City::factory()->createOne();
        $service = Service::factory()->createOne(['city_id' => $city->id]);
        $artifact = app(DocumentArtifactService::class)->store(
            'Geschützter Inhalt',
            'report',
            'text/plain',
            [],
            'service',
            (string) $service->id,
        );
        $member = User::factory()->createOne();
        $member->cities()->attach($city->id, ['permission' => 'r']);
        $foreign = User::factory()->createOne();

        $this->actingAs($member)
            ->get(route('documents.artifacts.download', ['artifact' => $artifact]))
            ->assertOk();
        $this->actingAs($foreign)
            ->get(route('documents.artifacts.download', ['artifact' => $artifact]))
            ->assertForbidden();
    }

    public function test_tampered_or_unowned_artifacts_are_rejected(): void
    {
        $service = app(DocumentArtifactService::class);
        $user = User::factory()->createOne();
        $artifact = $service->store('Original', 'note', 'text/plain', [], null, null, $user->id);
        Storage::put($artifact->path, 'Manipuliert');

        $this->actingAs($user)
            ->get(route('documents.artifacts.download', ['artifact' => $artifact]))
            ->assertStatus(409);

        $unowned = $service->store('Nicht zugeordnet', 'note', 'text/plain');
        $this->actingAs($user)
            ->get(route('documents.artifacts.download', ['artifact' => $unowned]))
            ->assertForbidden();
    }

    public function test_city_owner_artifact_is_accessible_to_members_only(): void
    {
        $city = City::factory()->createOne();
        $artifact = app(DocumentArtifactService::class)->store(
            'Gemeindeliste',
            'list',
            'text/plain',
            [],
            'city',
            (string) $city->id,
        );
        $member = User::factory()->createOne();
        $member->cities()->attach($city->id, ['permission' => 'r']);
        $foreign = User::factory()->createOne();

        $this->actingAs($member)
            ->get(route('documents.artifacts.download', ['artifact' => $artifact]))
            ->assertOk();
        $this->actingAs($foreign)
            ->get(route('documents.artifacts.download', ['artifact' => $artifact]))
            ->assertForbidden();
    }
}
