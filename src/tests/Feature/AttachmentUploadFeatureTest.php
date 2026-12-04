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

use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use ZipArchive;

/**
 * Prüft die HTTP-Oberfläche der resumierbaren Anhang-Uploads.
 */
class AttachmentUploadFeatureTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        Storage::fake();
        Permission::findOrCreate('gd-bearbeiten');
        Permission::findOrCreate('gd-allgemein-bearbeiten');
        $this->user = User::factory()->create();
        $this->user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $city = City::factory()->create();
        $this->service = Service::factory()->create(['city_id' => $city->id]);
        config(['attachments.upload.chunk_size' => 5]);
    }

    /**
     * Erzeugt JPEG-Bytes mit gültiger Signatur in der gewünschten Länge.
     *
     * @param  int  $size  Gewünschte Länge in Bytes.
     * @return string Bildinhalt mit JPEG-Magic-Bytes.
     */
    private function jpegBytes(int $size): string
    {
        return substr(str_pad("\xFF\xD8\xFF\xE0JFIF\x00", $size, 'a'), 0, $size);
    }

    /**
     * Erzeugt einen ZIP-Inhalt für Upload-Tests.
     *
     * @param  array<string, string>  $files  Dateiname => Inhalt.
     * @return string Vollständiger ZIP-Inhalt.
     */
    private function zipBytes(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'upload-feature-test-');
        self::assertIsString($path);
        try {
            $archive = new ZipArchive;
            self::assertTrue($archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
            foreach ($files as $name => $content) {
                self::assertTrue($archive->addFromString($name, $content));
            }
            $archive->close();
            $content = file_get_contents($path);
            self::assertIsString($content);

            return $content;
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * Liefert einen gültigen Start-Payload mit überschreibbaren Feldern.
     *
     * @param  array<string, mixed>  $overrides  Felder, die ersetzt werden sollen.
     * @return array<string, mixed> Start-Payload.
     */
    private function startPayload(array $overrides = []): array
    {
        return array_merge([
            'target_type' => Service::class,
            'target_id' => $this->service->id,
            'filename' => 'photo.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 10,
            'total_chunks' => 2,
            'title' => 'Werbebild',
        ], $overrides);
    }

    /**
     * Sendet einen Chunk mit gültiger Prüfsumme an eine Sitzung.
     *
     * @param  int  $session  Kennung der Upload-Sitzung.
     * @param  int  $index  Index des Chunks.
     * @param  string  $content  Rohinhalt des Chunks.
     */
    private function sendChunk(int $session, int $index, string $content): void
    {
        $this->withMiddleware()->actingAs($this->user, 'api')->call(
            'PUT',
            route('api.attachment-uploads.chunk', ['session' => $session, 'index' => $index]),
            [], [], [], [
                'CONTENT_TYPE' => 'application/octet-stream',
                'HTTP_X_CHUNK_CHECKSUM' => hash('sha256', $content),
            ], $content
        )->assertOk();
    }

    /** Ein großer Upload kann Chunks idempotent fortsetzen und wird genau einmal abgeschlossen. */
    public function test_large_upload_can_resume_idempotent_chunks_and_complete_once(): void
    {
        $start = $this->withMiddleware()->actingAs($this->user, 'api')->postJson(route('api.attachment-uploads.start'), [
            'target_type' => Service::class,
            'target_id' => $this->service->id,
            'filename' => 'photo.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 10,
            'total_chunks' => 2,
            'title' => 'Werbebild',
            'cut' => 'homepage',
        ]);

        $start->assertCreated()->assertJsonPath('chunkSize', 5);
        /** @var int $session */
        $session = $start->json('session');
        $content = $this->jpegBytes(10);
        $firstChunk = substr($content, 0, 5);
        $secondChunk = substr($content, 5);

        $first = $this->withMiddleware()->actingAs($this->user, 'api')->call(
            'PUT',
            route('api.attachment-uploads.chunk', ['session' => $session, 'index' => 0]),
            [], [], [], [
                'CONTENT_TYPE' => 'application/octet-stream',
                'HTTP_X_CHUNK_CHECKSUM' => hash('sha256', $firstChunk),
            ], $firstChunk
        );
        $first->assertOk()->assertJsonPath('received', [0]);

        $this->withMiddleware()->actingAs($this->user, 'api')
            ->getJson(route('api.attachment-uploads.status', ['session' => $session]))
            ->assertOk()
            ->assertJsonPath('received', [0]);

        $this->withMiddleware()->actingAs($this->user, 'api')->call(
            'PUT',
            route('api.attachment-uploads.chunk', ['session' => $session, 'index' => 0]),
            [], [], [], [
                'CONTENT_TYPE' => 'application/octet-stream',
                'HTTP_X_CHUNK_CHECKSUM' => hash('sha256', $firstChunk),
            ], $firstChunk
        )->assertOk();

        $this->withMiddleware()->actingAs($this->user, 'api')->call(
            'PUT',
            route('api.attachment-uploads.chunk', ['session' => $session, 'index' => 1]),
            [], [], [], [
                'CONTENT_TYPE' => 'application/octet-stream',
                'HTTP_X_CHUNK_CHECKSUM' => hash('sha256', $secondChunk),
            ], $secondChunk
        )->assertOk()->assertJsonPath('received', [0, 1]);

        $complete = $this->withMiddleware()->actingAs($this->user, 'api')
            ->postJson(route('api.attachment-uploads.complete', ['session' => $session]));

        $complete->assertOk();
        $this->service->refresh();
        $this->assertCount(1, $this->service->attachments);
        $attachment = $this->service->attachments->first();
        self::assertNotNull($attachment);
        $this->assertSame('homepage', $attachment->cut);

        $this->withMiddleware()->actingAs($this->user, 'api')
            ->postJson(route('api.attachment-uploads.complete', ['session' => $session]))
            ->assertOk();
        $this->service->refresh();
        $this->assertCount(1, $this->service->attachments);
    }

    /** Der Abschluss lehnt fehlende Chunks ab, ein Abbruch entfernt die Sitzung. */
    public function test_completion_rejects_missing_chunks_and_abort_removes_session(): void
    {
        $start = $this->withMiddleware()->actingAs($this->user, 'api')->postJson(route('api.attachment-uploads.start'), [
            'target_type' => Service::class,
            'target_id' => $this->service->id,
            'filename' => 'document.pdf',
            'mime_type' => 'application/pdf',
            'size' => 10,
            'total_chunks' => 2,
            'title' => 'Dokument',
        ]);
        /** @var int $session */
        $session = $start->json('session');

        $this->withMiddleware()->actingAs($this->user, 'api')
            ->postJson(route('api.attachment-uploads.complete', ['session' => $session]))
            ->assertUnprocessable();

        $this->withMiddleware()->actingAs($this->user, 'api')
            ->deleteJson(route('api.attachment-uploads.abort', ['session' => $session]))
            ->assertNoContent();
        $this->assertDatabaseMissing('attachment_upload_sessions', ['id' => $session]);
    }

    /** Ein Chunk ohne gültige Prüfsumme oder Länge wird abgelehnt. */
    public function test_chunk_requires_checksum_and_expected_length(): void
    {
        /** @var int $session */
        $session = $this->withMiddleware()->actingAs($this->user, 'api')
            ->postJson(route('api.attachment-uploads.start'), [
                'target_type' => Service::class,
                'target_id' => $this->service->id,
                'filename' => 'photo.jpg',
                'mime_type' => 'image/jpeg',
                'size' => 6,
                'total_chunks' => 2,
                'title' => 'Prüfung',
            ])->json('session');

        $this->withMiddleware()->actingAs($this->user, 'api')->call(
            'PUT',
            route('api.attachment-uploads.chunk', ['session' => $session, 'index' => 0]),
            [], [], [], [
                'CONTENT_TYPE' => 'application/octet-stream',
                'HTTP_ACCEPT' => 'application/json',
            ], '12345'
        )->assertUnprocessable();

        $this->withMiddleware()->actingAs($this->user, 'api')->deleteJson(
            route('api.attachment-uploads.abort', ['session' => $session])
        )->assertNoContent();
    }

    /** Nicht erlaubte Endungen und gefährliche Doppelendungen werden beim Start abgelehnt. */
    public function test_start_rejects_unallowed_and_dangerous_filenames(): void
    {
        $this->withMiddleware()->actingAs($this->user, 'api')
            ->postJson(route('api.attachment-uploads.start'), $this->startPayload([
                'filename' => 'installer.exe',
                'mime_type' => 'application/octet-stream',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filename');

        $this->withMiddleware()->actingAs($this->user, 'api')
            ->postJson(route('api.attachment-uploads.start'), $this->startPayload([
                'filename' => 'gottesdienst.php.jpg',
                'mime_type' => 'image/jpeg',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filename');

        $this->assertDatabaseCount('attachment_upload_sessions', 0);
    }

    /** Ein MIME-Typ, der nicht zur Endung passt, wird beim Start abgelehnt. */
    public function test_start_rejects_mime_type_mismatch(): void
    {
        $this->withMiddleware()->actingAs($this->user, 'api')
            ->postJson(route('api.attachment-uploads.start'), $this->startPayload([
                'filename' => 'bild.jpg',
                'mime_type' => 'application/pdf',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filename');

        $this->assertDatabaseCount('attachment_upload_sessions', 0);
    }

    /** Ein Abschluss mit Inhalt, der nicht zur Endung passt, legt keinen Anhang an. */
    public function test_completion_rejects_content_not_matching_extension(): void
    {
        /** @var int $session */
        $session = $this->withMiddleware()->actingAs($this->user, 'api')
            ->postJson(route('api.attachment-uploads.start'), $this->startPayload())
            ->json('session');
        $this->sendChunk($session, 0, '12345');
        $this->sendChunk($session, 1, '67890');

        $this->withMiddleware()->actingAs($this->user, 'api')
            ->postJson(route('api.attachment-uploads.complete', ['session' => $session]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filename');

        $this->assertDatabaseCount('attachments', 0);
    }

    /** Maximale Dateigröße und Nutzerkontingent werden beim Start durchgesetzt. */
    public function test_maximum_size_and_user_quota_are_enforced(): void
    {
        config(['attachments.upload.max_size' => 8]);
        $this->withMiddleware()->actingAs($this->user, 'api')
            ->postJson(route('api.attachment-uploads.start'), $this->startPayload(['size' => 9, 'total_chunks' => 2]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('size');

        config(['attachments.upload.max_size' => 100, 'attachments.upload.user_quota' => 12]);
        /** @var int $session */
        $session = $this->withMiddleware()->actingAs($this->user, 'api')
            ->postJson(route('api.attachment-uploads.start'), $this->startPayload())
            ->json('session');

        $this->withMiddleware()->actingAs($this->user, 'api')
            ->postJson(route('api.attachment-uploads.start'), $this->startPayload(['size' => 5, 'total_chunks' => 1]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('size');

        $this->withMiddleware()->actingAs($this->user, 'api')
            ->deleteJson(route('api.attachment-uploads.abort', ['session' => $session]))
            ->assertNoContent();

        $this->withMiddleware()->actingAs($this->user, 'api')
            ->postJson(route('api.attachment-uploads.start'), $this->startPayload(['size' => 5, 'total_chunks' => 1]))
            ->assertCreated();
        $this->assertDatabaseCount('attachment_upload_sessions', 1);
    }

    /** Ein Archiv mit zu großer entpackter Gesamtgröße wird beim Abschluss abgelehnt. */
    public function test_completion_rejects_archive_with_excessive_uncompressed_size(): void
    {
        config(['attachments.archives.max_uncompressed_size' => 100]);
        $content = $this->zipBytes(['gross.txt' => str_repeat('A', 2000)]);
        $size = strlen($content);
        $chunks = (int) ceil($size / 5);
        /** @var int $session */
        $session = $this->withMiddleware()->actingAs($this->user, 'api')
            ->postJson(route('api.attachment-uploads.start'), $this->startPayload([
                'filename' => 'archiv.zip',
                'mime_type' => 'application/zip',
                'size' => $size,
                'total_chunks' => $chunks,
            ]))
            ->json('session');
        for ($index = 0; $index < $chunks; $index++) {
            $this->sendChunk($session, $index, substr($content, $index * 5, 5));
        }

        $this->withMiddleware()->actingAs($this->user, 'api')
            ->postJson(route('api.attachment-uploads.complete', ['session' => $session]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filename');
        $this->assertDatabaseCount('attachments', 0);
    }
}
