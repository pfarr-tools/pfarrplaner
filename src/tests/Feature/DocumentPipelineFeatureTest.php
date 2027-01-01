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
use App\Documents\Providers\ArrayDocumentDataProvider;
use App\Documents\Renderers\BladeDocumentRenderer;
use App\Documents\Renderers\CsvDocumentRenderer;
use App\Documents\Renderers\ExcelDocumentRenderer;
use App\Documents\Renderers\HtmlDocumentRenderer;
use App\Documents\Renderers\IcsDocumentRenderer;
use App\Documents\Renderers\PdfDocumentRenderer;
use App\Documents\Renderers\WordDocumentRenderer;
use App\Models\DocumentArtifact;
use App\Models\People\User;
use App\Services\DocumentArtifactService;
use App\Services\DocumentPipelineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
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

    public function test_blade_renderer_integrates_existing_views_into_pipeline(): void
    {
        Storage::fake();
        $directory = storage_path('framework/testing/views-blade-renderer');
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        file_put_contents(
            $directory.'/summary.blade.php',
            '<h2>{{ $title }}</h2><p>{{ $body }}</p>',
        );
        View::getFinder()->addLocation($directory);
        $provider = new class implements DocumentDataProvider
        {
            public function key(): string
            {
                return 'blade';
            }

            public function provide(array $parameters): array
            {
                return ['title' => 'Bericht', 'body' => 'Inhalt'];
            }
        };
        $artifact = app(DocumentPipelineService::class)->render(
            $provider,
            new BladeDocumentRenderer('summary'),
            ['month' => 'Januar'],
        );

        self::assertSame('html', $artifact->kind);
        self::assertStringContainsString('<h2>Bericht</h2>', app(DocumentArtifactService::class)->read($artifact));
        @unlink($directory.'/summary.blade.php');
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

    public function test_specialized_office_and_pdf_renderers_store_typed_artifacts(): void
    {
        Storage::fake();
        $pipeline = app(DocumentPipelineService::class);
        $provider = new ArrayDocumentDataProvider('report-data', ['title' => 'Bericht', 'body' => 'Inhalt']);
        $pdf = $pipeline->render(
            $provider,
            new PdfDocumentRenderer(renderer: static fn (): string => '%PDF-1.4 Test'),
        );
        self::assertSame('pdf', $pdf->kind);
        self::assertSame('application/pdf', $pdf->mime_type);
        self::assertSame('pdf', pathinfo($pdf->path, PATHINFO_EXTENSION));
        self::assertSame('%PDF-1.4 Test', app(DocumentArtifactService::class)->read($pdf));
        self::assertSame('report-data', $pdf->snapshot['provider'] ?? null);

        $word = $pipeline->render($provider, new WordDocumentRenderer);
        self::assertSame('docx', $word->kind);
        self::assertSame('application/vnd.openxmlformats-officedocument.wordprocessingml.document', $word->mime_type);
        self::assertStringStartsWith('PK', app(DocumentArtifactService::class)->read($word));

        $excel = $pipeline->render(
            new ArrayDocumentDataProvider('rows', ['headers' => ['Name', 'Wert'], 'rows' => [['Alpha', '=SUM(A1)']]]),
            new ExcelDocumentRenderer,
        );
        self::assertSame('xlsx', $excel->kind);
        self::assertStringStartsWith('PK', app(DocumentArtifactService::class)->read($excel));
    }

    public function test_csv_and_ics_renderers_preserve_formats_and_escape_formulas(): void
    {
        Storage::fake();
        $pipeline = app(DocumentPipelineService::class);
        $csv = $pipeline->render(
            new ArrayDocumentDataProvider('csv', [
                'headers' => ['Name', 'Formel'],
                'rows' => [['Alpha', '=SUM(A1)']],
            ]),
            new CsvDocumentRenderer,
        );
        self::assertSame('csv', $csv->kind);
        self::assertSame('text/csv', $csv->mime_type);
        self::assertSame('csv', pathinfo($csv->path, PATHINFO_EXTENSION));
        $csvContent = app(DocumentArtifactService::class)->read($csv);
        self::assertStringContainsString('Name', $csvContent);
        self::assertStringContainsString("'=SUM(A1)", $csvContent);

        $ics = $pipeline->render(
            new ArrayDocumentDataProvider('calendar', ['ics' => "BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n"]),
            new IcsDocumentRenderer,
        );
        self::assertSame('ics', $ics->kind);
        self::assertSame('text/calendar', $ics->mime_type);
        self::assertSame('ics', pathinfo($ics->path, PATHINFO_EXTENSION));
        self::assertStringStartsWith('BEGIN:VCALENDAR', app(DocumentArtifactService::class)->read($ics));
    }
}
