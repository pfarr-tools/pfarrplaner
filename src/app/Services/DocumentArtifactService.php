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

namespace App\Services;

use App\Models\DocumentArtifact;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Speichert und verifiziert unveränderliche Dokumentartefakte im konfigurierten privaten Objektspeicher.
 */
class DocumentArtifactService
{
    /**
     * Speichert einen Inhalt einmalig unter einer UUID und protokolliert Metadaten.
     *
     * @param  array<string, mixed>  $snapshot  Normalisierte Erzeugungsmetadaten.
     *
     * @throws RuntimeException Wenn Typ, MIME-Typ oder Speicherung ungültig sind.
     */
    public function store(
        string $content,
        string $kind,
        string $mimeType,
        array $snapshot = [],
        ?string $ownerType = null,
        ?string $ownerId = null,
        ?int $createdBy = null,
    ): DocumentArtifact {
        if (trim($kind) === '' || trim($mimeType) === '') {
            throw new RuntimeException('Dokumentartefakt benötigt Typ und MIME-Typ.');
        }
        $uuid = (string) Str::uuid();
        $extension = $this->extensionFor($mimeType);
        $path = 'document-artifacts/'.$uuid.($extension !== '' ? '.'.$extension : '');
        $disk = $this->disk();
        if (! $disk->put($path, $content)) {
            throw new RuntimeException('Dokumentartefakt konnte nicht gespeichert werden.');
        }
        $checksum = hash('sha256', $content);

        try {
            return DocumentArtifact::query()->create([
                'uuid' => $uuid,
                'owner_type' => $ownerType,
                'owner_id' => $ownerId,
                'kind' => $kind,
                'mime_type' => $mimeType,
                'path' => $path,
                'checksum' => $checksum,
                'size' => strlen($content),
                'snapshot' => $snapshot,
                'created_by' => $createdBy,
            ]);
        } catch (Throwable $exception) {
            $disk->delete($path);
            throw $exception;
        }
    }

    /**
     * Öffnet einen integritätsgeprüften, lesbaren Stream für private Artefakte.
     *
     * Die Datei wird blockweise in einen temporären Stream kopiert und dabei
     * gegen Größe und SHA-256-Prüfsumme verifiziert, bevor Bytes ausgeliefert
     * werden. Interne Speicherpfade werden nicht nach außen gegeben.
     *
     * @return resource Lesbarer, auf den Anfang zurückgesetzter Stream.
     *
     * @throws RuntimeException Wenn die Datei fehlt, nicht lesbar oder manipuliert ist.
     */
    public function openVerifiedStream(DocumentArtifact $artifact)
    {
        $source = $this->disk()->readStream($artifact->path);
        if (! is_resource($source)) {
            throw new RuntimeException('Dokumentartefakt konnte nicht geöffnet werden.');
        }
        $target = fopen('php://temp/maxmemory:2097152', 'w+b');
        if (! is_resource($target)) {
            fclose($source);
            throw new RuntimeException('Dokumentartefakt konnte nicht zwischengespeichert werden.');
        }
        $hash = hash_init('sha256');
        $length = 0;
        try {
            while (! feof($source)) {
                $chunk = fread($source, 8192);
                if (! is_string($chunk)) {
                    throw new RuntimeException('Dokumentartefakt konnten nicht gelesen werden.');
                }
                if ($chunk === '') {
                    continue;
                }
                $length += strlen($chunk);
                hash_update($hash, $chunk);
                if (fwrite($target, $chunk) === false) {
                    throw new RuntimeException('Dokumentartefakt konnte nicht gepuffert werden.');
                }
            }
        } finally {
            fclose($source);
        }
        $checksum = hash_final($hash);
        if ($length !== $artifact->size || ! hash_equals($artifact->checksum, $checksum)) {
            fclose($target);
            throw new RuntimeException('Dokumentartefakt ist nicht mehr integer.');
        }
        rewind($target);

        return $target;
    }

    /**
     * Prüft, ob das gespeicherte Artefakt noch seinem Prüfsummen-Snapshot entspricht.
     */
    public function verify(DocumentArtifact $artifact): bool
    {
        $content = $this->disk()->get($artifact->path);

        return is_string($content)
            && strlen($content) === $artifact->size
            && hash('sha256', $content) === $artifact->checksum;
    }

    /**
     * Liefert den gespeicherten Inhalt eines verifizierten Artefakts.
     *
     * @throws RuntimeException Wenn das Artefakt fehlt oder manipuliert wurde.
     */
    public function read(DocumentArtifact $artifact): string
    {
        $content = $this->disk()->get($artifact->path);
        if (! is_string($content)
            || strlen($content) !== $artifact->size
            || hash('sha256', $content) !== $artifact->checksum) {
            throw new RuntimeException('Dokumentartefakt ist nicht mehr integer.');
        }

        return $content;
    }

    /**
     * Entfernt abgelaufene Dokumentartefakte inklusive gespeicherter Dateien.
     */
    public function prune(int $retentionDays): int
    {
        $cutoff = now()->subDays(max(0, $retentionDays));
        $artifacts = DocumentArtifact::query()->where('created_at', '<', $cutoff)->get();
        $disk = $this->disk();
        $deleted = 0;
        foreach ($artifacts as $artifact) {
            if (! $artifact instanceof DocumentArtifact) {
                continue;
            }
            if ($disk->exists($artifact->path) && ! $disk->delete($artifact->path)) {
                Log::warning('Dokumentartefaktdatei konnte nicht entfernt werden.', [
                    'artifact_uuid' => $artifact->uuid,
                    'kind' => $artifact->kind,
                ]);

                continue;
            }
            $removed = DocumentArtifact::query()->whereKey($artifact->getKey())->delete();
            if (! is_numeric($removed) || (int) $removed < 1) {
                continue;
            }
            $deleted += (int) $removed;
            Log::info('Dokumentartefakt bereinigt.', [
                'artifact_uuid' => $artifact->uuid,
                'kind' => $artifact->kind,
            ]);
        }

        return $deleted;
    }

    /**
     * Entfernt Artefakte nach Ablauf der konfigurierten Aufbewahrungsfrist.
     */
    public function pruneExpired(): int
    {
        $days = config('documents.retention_days', 90);

        return $this->prune(is_numeric($days) ? max(0, (int) $days) : 90);
    }

    /**
     * Erzeugt einen sicheren Download-Dateinamen für ein Artefakt.
     */
    public function downloadFilename(DocumentArtifact $artifact): string
    {
        $base = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $artifact->kind), '-.');
        if ($base === '') {
            $base = 'dokument';
        }
        $extension = pathinfo($artifact->path, PATHINFO_EXTENSION);

        return $base.'-'.$artifact->uuid.($extension !== '' ? '.'.$extension : '');
    }

    /**
     * Liefert das konfigurierte Speichermedium; ohne Angabe gilt der Standarddisk.
     */
    private function disk(): Filesystem
    {
        $disk = config('documents.artifact_disk');
        if (is_string($disk) && trim($disk) !== '') {
            return Storage::disk($disk);
        }

        return Storage::disk();
    }

    /**
     * Ermittelt die Dateiendung für einen bekannten MIME-Typ.
     */
    private function extensionFor(string $mimeType): string
    {
        return match ($mimeType) {
            'application/pdf' => 'pdf',
            'text/calendar' => 'ics',
            'text/plain' => 'txt',
            'text/html' => 'html',
            'text/csv' => 'csv',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
            default => '',
        };
    }
}
