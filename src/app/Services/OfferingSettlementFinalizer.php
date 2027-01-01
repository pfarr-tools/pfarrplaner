<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $
 */

namespace App\Services;

use App\Documents\PDF;
use App\Models\DocumentArtifact;
use App\Models\OfferingSettlement;
use App\Models\People\User;
use App\Models\Service;
use App\Workflows\OfferingSettlementState;
use App\Workflows\OfferingSettlementTransitionService;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Atomically finalize, archive and verify an electronically signed offering.
 */
class OfferingSettlementFinalizer
{
    /**
     * @param  OfferingSignatureService  $signatures  Signature validator.
     * @param  Closure|null  $pdfRenderer  Optional renderer for isolated tests.
     * @param  DocumentArtifactService|null  $artifacts  Optional artifact service for isolated tests.
     * @param  OfferingSettlementTransitionService|null  $transitions  Optional transition service for isolated tests.
     */
    public function __construct(
        private readonly OfferingSignatureService $signatures,
        private readonly ?Closure $pdfRenderer = null,
        private readonly ?DocumentArtifactService $artifacts = null,
        private readonly ?OfferingSettlementTransitionService $transitions = null,
    ) {}

    /**
     * Run a finalization callback inside a single database transaction.
     *
     * The callback is invoked immediately, so failures propagate to the caller
     * and roll back every object and database write made by the callback.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback  Finalization steps to execute.
     *
     * @param-immediately-invoked-callable $callback
     *
     * @return TResult Value returned by the callback.
     */
    private function transaction(Closure $callback): mixed
    {
        return DB::transaction($callback);
    }

    /**
     * Finalize the current service revision, returning an existing final record on repeat.
     *
     * @param  Service  $service  Service with saved offering fields.
     * @param  list<array{name: string, image: string}>  $input  Signatures from the public form.
     * @return OfferingSettlement Finalized settlement.
     *
     * @throws ValidationException When names or images are invalid.
     */
    public function finalize(Service $service, array $input): OfferingSettlement
    {
        return $this->transaction(function () use ($service, $input): OfferingSettlement {
            /** @var Service $lockedService The row lock serializes finalization of this service. */
            $lockedService = Service::query()->whereKey($service->getKey())->lockForUpdate()->firstOrFail();
            $signatures = $this->validatedSignatures($lockedService, $input);
            $snapshot = $this->signatures->canonicalSnapshot($lockedService, array_map(
                static fn (array $signature): array => [
                    'name' => $signature['name'],
                    'image' => hash('sha256', $signature['image']),
                ],
                $signatures,
            ));
            $snapshotHash = hash('sha256', $this->canonicalJson($snapshot));

            $existing = OfferingSettlement::query()
                ->where('service_id', $lockedService->id)
                ->where('status', OfferingSettlementState::FINALIZED->value)
                ->latest('revision')
                ->first();
            if ($existing !== null) {
                return $existing;
            }

            $maxRevision = OfferingSettlement::query()->where('service_id', $lockedService->id)->max('revision');
            $revision = (is_numeric($maxRevision) ? (int) $maxRevision : 0) + 1;
            $settlement = OfferingSettlement::query()->create([
                'service_id' => $lockedService->id,
                'revision' => $revision,
                'snapshot' => $snapshot,
                'signatures' => [],
                'status' => OfferingSettlementState::PENDING->value,
                'snapshot_hash' => $snapshotHash,
            ]);
            $writtenPaths = [];

            try {
                $signatureMetadata = [];
                foreach ($signatures as $index => $signature) {
                    $path = $this->signaturePath($settlement, $index);
                    $this->putOrFail($path, $signature['image']);
                    $writtenPaths[] = $path;
                    $signatureMetadata[] = [
                        'name' => $signature['name'],
                        'path' => $path,
                        'hash' => hash('sha256', $signature['image']),
                    ];
                }

                $settlement->update([
                    'signatures' => $signatureMetadata,
                    'finalized_at' => now(),
                ]);
                $settlement->refresh();
                $settlement = $this->transitionService()->transition(
                    $settlement,
                    OfferingSettlementState::FINALIZED,
                    null,
                    'Opferabrechnung finalisiert',
                    [
                        'revision' => $settlement->revision,
                        'snapshot_hash' => $settlement->snapshot_hash,
                    ],
                );
                $pdf = $this->renderPdf($lockedService, $settlement);
                $pdfPath = $this->pdfPath($settlement);
                $this->putOrFail($pdfPath, $pdf);
                $writtenPaths[] = $pdfPath;

                $manifest = $this->manifest($settlement->refresh(), $pdf);
                $settlement->update([
                    'manifest' => $manifest,
                    'manifest_hash' => hash('sha256', $this->canonicalJson($manifest)),
                    'pdf_path' => $pdfPath,
                    'pdf_hash' => hash('sha256', $pdf),
                ]);
                $settlement->refresh();
                $this->storeArtifact($settlement, $pdf);

                return $settlement->refresh();
            } catch (\Throwable $exception) {
                Storage::delete($writtenPaths);
                throw $exception;
            }
        });
    }

    /**
     * Verify all hashes in a finalized settlement against private storage.
     *
     * @param  OfferingSettlement  $settlement  Settlement to verify.
     * @return bool Whether every linked object matches its recorded hash.
     */
    public function verify(OfferingSettlement $settlement): bool
    {
        $pdfPath = $settlement->pdf_path;
        if ($settlement->status !== OfferingSettlementState::FINALIZED->value || ! is_string($pdfPath) || $pdfPath === '' || ! Storage::exists($pdfPath)) {
            return false;
        }
        $pdf = Storage::get($pdfPath);
        if (! is_string($pdf) || hash('sha256', $pdf) !== $settlement->pdf_hash) {
            return false;
        }
        /** @var array<int, array{hash: string, path: string}> $storedSignatures */
        $storedSignatures = is_array($settlement->signatures) ? $settlement->signatures : [];
        foreach ($storedSignatures as $signature) {
            $path = $signature['path'] ?? null;
            $hash = $signature['hash'] ?? null;
            if (! is_string($path) || ! is_string($hash)) {
                return false;
            }
            $contents = Storage::get($path);
            if (! is_string($contents) || hash('sha256', $contents) !== $hash) {
                return false;
            }
        }

        /** @var array<string, mixed> $manifest */
        $manifest = is_array($settlement->manifest) ? $settlement->manifest : [];
        if (hash('sha256', $this->canonicalJson($manifest)) !== $settlement->manifest_hash) {
            return false;
        }
        $settlementKey = $this->stringId($settlement->getKey());
        $artifact = $settlementKey === null ? null : DocumentArtifact::query()
            ->where('owner_type', 'offering_settlement')
            ->where('owner_id', $settlementKey)
            ->where('kind', 'offering-certificate')
            ->latest('id')
            ->first();
        if ($artifact instanceof DocumentArtifact
            && (! $this->artifactService()->verify($artifact) || $artifact->checksum !== $settlement->pdf_hash)) {
            return false;
        }
        $signature = $manifest['signature'] ?? null;
        $keyId = $manifest['key_id'] ?? null;
        unset($manifest['signature']);

        return is_string($signature)
            && is_string($keyId)
            && hash_equals(hash('sha256', is_string(config('app.key')) ? config('app.key') : ''), $keyId)
            && hash_equals(
                hash_hmac('sha256', $this->canonicalJson($manifest), is_string(config('app.key')) ? config('app.key') : ''),
                $signature,
            );
    }

    /**
     * Speichert das endgültige PDF zusätzlich als unveränderliches Dokumentartefakt.
     */
    private function storeArtifact(OfferingSettlement $settlement, string $pdf): void
    {
        $settlementKey = $this->stringId($settlement->getKey());
        if ($settlementKey === null) {
            throw new RuntimeException('Die Opferabrechnung besitzt keine gültige Kennung.');
        }
        $user = Auth::user();
        $createdBy = $user instanceof User ? $this->integerId($user->getKey()) : null;
        $this->artifactService()->store(
            $pdf,
            'offering-certificate',
            'application/pdf',
            [
                'service_id' => $settlement->service_id,
                'settlement_id' => $settlement->getKey(),
                'revision' => $settlement->revision,
                'snapshot_hash' => $settlement->snapshot_hash,
                'manifest_hash' => $settlement->manifest_hash,
                'pdf_hash' => $settlement->pdf_hash,
            ],
            'offering_settlement',
            $settlementKey,
            $createdBy,
        );
    }

    /**
     * Normalisiert eine Kennung auf einen nichtleeren Textwert.
     */
    private function stringId(mixed $value): ?string
    {
        if (is_int($value) || (is_string($value) && $value !== '')) {
            return (string) $value;
        }

        return null;
    }

    /**
     * Normalisiert eine Kennung auf eine positive Ganzzahl.
     */
    private function integerId(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        return null;
    }

    /**
     * Liefert den konfigurierten oder injizierten Artefaktdienst.
     */
    private function artifactService(): DocumentArtifactService
    {
        return $this->artifacts ?? app(DocumentArtifactService::class);
    }

    /**
     * Liefert den konfigurierten oder injizierten Übergangsdienst.
     */
    private function transitionService(): OfferingSettlementTransitionService
    {
        return $this->transitions ?? app(OfferingSettlementTransitionService::class);
    }

    /**
     * Validate names and decode every submitted image.
     *
     * @param  Service  $service  Service being signed.
     * @param  list<array{name: string, image: string}>  $input  Submitted signatures.
     * @return list<array{name: string, image: string}> Validated signatures.
     *
     * @throws ValidationException When the set is incomplete or invalid.
     */
    private function validatedSignatures(Service $service, array $input): array
    {
        $names = collect([$service->offerings_counter1, $service->offerings_counter2])
            ->map(static fn (mixed $name): string => trim((string) $name))
            ->filter()
            ->values()
            ->all();
        if ($names === [] || count($input) !== count($names)) {
            throw ValidationException::withMessages(['signatures' => 'Für jede Opferzähler:in ist eine Unterschrift erforderlich.']);
        }

        $validated = [];
        foreach ($names as $name) {
            $submitted = collect($input)->firstWhere('name', $name);
            if (! is_array($submitted) || ! isset($submitted['image'])) {
                throw ValidationException::withMessages(['signatures' => "Die Unterschrift von {$name} fehlt."]);
            }
            $image = $submitted['image'];
            if (! is_string($image)) {
                throw ValidationException::withMessages(['signatures' => "Die Unterschrift von {$name} ist ungültig."]);
            }
            $validated[] = ['name' => $name, 'image' => $this->signatures->validateImage($image)];
        }

        return $validated;
    }

    /**
     * Render the final PDF from the immutable settlement data.
     *
     * @param  Service  $service  Service represented by the PDF.
     * @param  OfferingSettlement  $settlement  Settlement metadata.
     * @return string PDF bytes.
     */
    private function renderPdf(Service $service, OfferingSettlement $settlement): string
    {
        if ($this->pdfRenderer !== null) {
            $rendered = ($this->pdfRenderer)($service, $settlement);

            return is_string($rendered) ? $rendered : '';
        }

        return PDF::fromView('reports.offeringcertificate.render', compact('service', 'settlement'))->pdf();
    }

    /**
     * Build the signed manifest for one finalized settlement.
     *
     * @param  OfferingSettlement  $settlement  Settlement metadata.
     * @param  string  $pdf  Archived PDF bytes.
     * @return array<string, mixed> Manifest contents.
     */
    private function manifest(OfferingSettlement $settlement, string $pdf): array
    {
        /** @var array<string, mixed> $payload */
        $payload = [
            'settlement_id' => $settlement->id,
            'service_id' => $settlement->service_id,
            'revision' => $settlement->revision,
            'snapshot_hash' => $settlement->snapshot_hash,
            'signatures' => $settlement->signatures,
            'pdf_hash' => hash('sha256', $pdf),
        ];
        $payload['key_id'] = hash('sha256', is_string(config('app.key')) ? config('app.key') : '');
        $payload['signature'] = hash_hmac('sha256', $this->canonicalJson($payload), is_string(config('app.key')) ? config('app.key') : '');

        return $payload;
    }

    /**
     * Return a stable JSON encoding for all integrity calculations.
     *
     * @param  array<string, mixed>  $value  Data to encode.
     * @return string Canonical JSON.
     */
    private function canonicalJson(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    /**
     * Store bytes on the private disk or fail finalization.
     *
     * @param  string  $path  Private path.
     * @param  string  $contents  File contents.
     */
    private function putOrFail(string $path, string $contents): void
    {
        if (! Storage::put($path, $contents)) {
            throw new RuntimeException('Die Opferurkunde konnte nicht archiviert werden.');
        }
    }

    /** @return string Private signature path. */
    private function signaturePath(OfferingSettlement $settlement, int $index): string
    {
        return "offering-settlements/{$settlement->service_id}/{$settlement->revision}/signature-{$index}.png";
    }

    /** @return string Private PDF path. */
    private function pdfPath(OfferingSettlement $settlement): string
    {
        return "offering-settlements/{$settlement->service_id}/{$settlement->revision}/certificate.pdf";
    }
}
