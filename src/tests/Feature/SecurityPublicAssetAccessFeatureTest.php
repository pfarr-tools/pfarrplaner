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
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class SecurityPublicAssetAccessFeatureTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ForceDomain::class);
        $defaultDisk = config('filesystems.default');
        self::assertIsString($defaultDisk);
        Storage::fake($defaultDisk);
    }

    public function test_guest_can_access_image_without_signature(): void
    {
        $path = 'security-test-image-'.uniqid().'.png';
        Storage::put('attachments/'.$path, 'test');

        $this->get(route('image', ['path' => $path]))
            ->assertOk();
    }

    public function test_signed_image_url_remains_accessible_without_login(): void
    {
        $path = 'security-test-signed-image-'.uniqid().'.png';
        Storage::put('attachments/'.$path, 'test');

        $this->get(URL::signedRoute('image', ['path' => $path]))
            ->assertOk();
    }

    public function test_guest_cannot_access_storage_download_without_signature(): void
    {
        $path = 'security-test-file-'.uniqid().'.pdf';
        Storage::put('attachments/'.$path, 'test');

        $this->get(route('storage', ['path' => pathinfo($path, PATHINFO_FILENAME), 'prettyName' => basename($path)]))
            ->assertUnauthorized();
    }

    public function test_guest_cannot_open_vacation_embed(): void
    {
        $user = User::factory()->create();

        $this->get(route('embed.user.vacations', ['user' => $user->id]))
            ->assertRedirect(route('login'));
    }
}
