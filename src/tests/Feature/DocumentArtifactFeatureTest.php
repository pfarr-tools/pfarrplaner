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
use App\Services\DocumentArtifactService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

/**
 * Prüft unveränderliche Dokumentartefakte, Prüfsummen und Zugriff.
 */
class DocumentArtifactFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_checksum_snapshot_and_verify(): void
    {
        Storage::fake();
        $user = User::factory()->createOne();
        $service = app(DocumentArtifactService::class);
        $content = '%PDF-1.4 Testinhalt';

        $artifact = $service->store(
            $content,
            'offering-certificate',
            'application/pdf',
            ['service_id' => 42, 'revision' => 1],
            'service',
            '42',
            $user->id,
        );

        self::assertSame(hash('sha256', $content), $artifact->checksum);
        self::assertSame(strlen($content), $artifact->size);
        self::assertSame('pdf', pathinfo($artifact->path, PATHINFO_EXTENSION));
        self::assertSame(['service_id' => 42, 'revision' => 1], $artifact->snapshot);
        self::assertTrue(Storage::exists($artifact->path));
        self::assertTrue($service->verify($artifact));
        self::assertSame($content, $service->read($artifact));
    }

    public function test_tampered_artifact_is_rejected_and_model_is_immutable(): void
    {
        Storage::fake();
        $service = app(DocumentArtifactService::class);
        $artifact = $service->store('Inhalt', 'note', 'text/plain');
        Storage::put($artifact->path, 'Manipuliert');

        self::assertFalse($service->verify($artifact));
        $rejectedRead = false;
        try {
            $service->read($artifact);
        } catch (\RuntimeException) {
            $rejectedRead = true;
        }
        self::assertTrue($rejectedRead);

        $rejectedUpdate = false;
        try {
            $artifact->update(['kind' => 'other']);
        } catch (LogicException) {
            $rejectedUpdate = true;
        }
        self::assertTrue($rejectedUpdate);
        $fresh = $artifact->fresh();
        self::assertNotNull($fresh);
        self::assertSame('note', $fresh->kind);
    }

    public function test_configured_artifact_disk_is_used_for_storage_and_reads(): void
    {
        Storage::fake('documents');
        config(['documents.artifact_disk' => 'documents']);
        $service = app(DocumentArtifactService::class);
        $artifact = $service->store('Inhalt', 'note', 'text/plain');

        Storage::disk('documents')->assertExists($artifact->path);
        Storage::disk('local')->assertMissing($artifact->path);
        self::assertTrue($service->verify($artifact));
        self::assertSame('Inhalt', $service->read($artifact));
    }
}
