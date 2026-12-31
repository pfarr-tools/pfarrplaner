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

use App\Documents\Contracts\DocumentDataProvider;
use App\Documents\Contracts\DocumentRenderer;
use App\Documents\Renderers\HtmlDocumentRenderer;
use App\Models\DocumentArtifact;
use App\Models\People\User;
use App\Services\DocumentArtifactService;
use App\Services\DocumentPipelineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Prüft Dokumentenpipeline, Snapshots, Integrität und Aufbewahrungsbereinigung.
 */
class DocumentPipelineFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_pipeline_stores_provider_snapshot_and_html_artifact(): void
    {
        Storage::fake();
        $user = User::factory()->createOne();
        $provider = new class implements DocumentDataProvider
        {
            public function key(): string
            {
                return 'notice';
            }

            public function provide(array $parameters): array
            {
                $name = $parameters['name'] ?? null;

                return ['title' => 'Hinweis', 'body' => 'Inhalt für '.(is_scalar($name) ? (string) $name : 'niemand')];
            }
        };
        $artifact = app(DocumentPipelineService::class)->render(
            $provider,
            new HtmlDocumentRenderer,
            ['name' => 'Gemeinde'],
            'service',
            '7',
            $user->id,
        );

        self::assertSame('html', $artifact->kind);
        self::assertSame('text/html', $artifact->mime_type);
        self::assertSame('html', pathinfo($artifact->path, PATHINFO_EXTENSION));
        self::assertSame('notice', $artifact->snapshot['provider'] ?? null);
        self::assertSame(['name' => 'Gemeinde'], $artifact->snapshot['parameters'] ?? null);
        self::assertStringContainsString('Inhalt für Gemeinde', app(DocumentArtifactService::class)->read($artifact));
        self::assertTrue(app(DocumentArtifactService::class)->verify($artifact));
    }

    public function test_custom_renderer_contract_and_retention_pruning(): void
    {
        Storage::fake();
        $provider = new class implements DocumentDataProvider
        {
            public function key(): string
            {
                return 'plain';
            }

            public function provide(array $parameters): array
            {
                return ['text' => 'Zeile'];
            }
        };
        $renderer = new class implements DocumentRenderer
        {
            public function kind(): string
            {
                return 'note';
            }

            public function mimeType(): string
            {
                return 'text/plain';
            }

            public function render(array $data): string
            {
                return is_string($data['text'] ?? null) ? $data['text'] : '';
            }
        };
        $service = app(DocumentArtifactService::class);
        $artifact = app(DocumentPipelineService::class)->render($provider, $renderer);
        self::assertSame('Zeile', $service->read($artifact));

        DB::table('document_artifacts')->where('id', $artifact->id)->update([
            'created_at' => now()->subDays(120),
        ]);
        config(['documents.retention_days' => 90]);
        self::assertSame(1, $service->pruneExpired());
        self::assertNull(DocumentArtifact::query()->find($artifact->id));
        self::assertFalse(Storage::exists($artifact->path));
    }

    public function test_document_prune_command_removes_expired_artifacts(): void
    {
        Storage::fake();
        $service = app(DocumentArtifactService::class);
        $artifact = $service->store('Alt', 'note', 'text/plain');
        DB::table('document_artifacts')->where('id', $artifact->id)->update([
            'created_at' => now()->subDays(45),
        ]);
        self::assertSame(0, Artisan::call('documents:prune', ['--days' => 30]));
        self::assertNull(DocumentArtifact::query()->find($artifact->id));
    }
}
