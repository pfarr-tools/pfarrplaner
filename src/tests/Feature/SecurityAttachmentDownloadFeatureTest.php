<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** Verify access to model-bound attachment downloads follows city permissions. */
class SecurityAttachmentDownloadFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Isolate attachment bytes from the configured development filesystem.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $defaultDisk = config('filesystems.default');
        self::assertIsString($defaultDisk);
        Storage::fake($defaultDisk);
        Permission::findOrCreate('gd-bearbeiten');
    }

    /**
     * A guest is redirected to login before downloading a model-bound attachment.
     */
    public function test_guest_is_redirected_to_login(): void
    {
        [$attachment] = $this->createAttachment();

        $this->get(route('attachment', ['attachment' => $attachment]))
            ->assertRedirect(route('login'));
    }

    /**
     * A guest with the valid bearer signature can download an attachment.
     */
    public function test_guest_can_download_attachment_with_a_valid_signature(): void
    {
        [$attachment] = $this->createAttachment();
        $signedUrl = URL::signedRoute('storage', [
            'path' => pathinfo($attachment->file, PATHINFO_FILENAME),
            'prettyName' => basename($attachment->file),
        ]);

        $this->get($signedUrl)
            ->assertOk();
    }

    /**
     * A user without permission for the owning city cannot download the attachment.
     */
    public function test_user_without_city_permission_cannot_download_attachment(): void
    {
        [$attachment] = $this->createAttachment();
        $user = User::factory()->create();
        $user->givePermissionTo('gd-bearbeiten');
        $user->writableCities()->attach(City::factory()->create()->id, ['permission' => 'w']);

        $this->actingAs($user)
            ->get(route('attachment', ['attachment' => $attachment]))
            ->assertForbidden();

        $this->get(route('storage', [
            'path' => pathinfo($attachment->file, PATHINFO_FILENAME),
            'prettyName' => basename($attachment->file),
        ]))->assertForbidden();
    }

    /**
     * A user with write permission for the owning city can download the attachment.
     */
    public function test_user_with_city_permission_can_download_attachment(): void
    {
        [$attachment, , $city] = $this->createAttachment();
        $user = User::factory()->create();
        $user->givePermissionTo('gd-bearbeiten');
        $user->writableCities()->attach($city->id, ['permission' => 'w']);

        $this->actingAs($user)
            ->get(route('attachment', ['attachment' => $attachment]))
            ->assertOk();

        $this->get(route('storage', [
            'path' => pathinfo($attachment->file, PATHINFO_FILENAME),
            'prettyName' => basename($attachment->file),
        ]))->assertOk();
    }

    /**
     * Create a service-owned attachment in a city and seed its isolated file contents.
     *
     * @return array{Attachment, Service, City} Attachment, owning service and city.
     */
    private function createAttachment(): array
    {
        $city = City::factory()->create();
        $service = Service::factory()->create(['city_id' => $city->id]);
        $attachment = Attachment::factory()->create([
            'attachable_id' => $service->id,
            'attachable_type' => Service::class,
        ]);
        Storage::put($attachment->file, 'private attachment contents');

        return [$attachment, $service, $city];
    }
}
