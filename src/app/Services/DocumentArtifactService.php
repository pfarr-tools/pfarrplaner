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
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Speichert und verifiziert unveränderliche Dokumentartefakte im konfigurierten Objektspeicher.
 */
class DocumentArtifactService
{
    /**
     * Speichert einen Inhalt einmalig unter einer UUID und protokolliert Metadaten.
     *
     * @param  array<string, mixed>  $snapshot  Normalisierte Erzeugungsmetadaten.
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
        $uuid = (string) Str::uuid();
        $extension = $this->extensionFor($mimeType);
        $path = 'document-artifacts/'.$uuid.($extension !== '' ? '.'.$extension : '');
        if (! Storage::put($path, $content)) {
            throw new RuntimeException('Dokumentartefakt konnte nicht gespeichert werden.');
        }
        $checksum = hash('sha256', $content);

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
    }

    /**
     * Prüft, ob das gespeicherte Artefakt noch seinem Prüfsummen-Snapshot entspricht.
     */
    public function verify(DocumentArtifact $artifact): bool
    {
        $content = Storage::get($artifact->path);

        return is_string($content) && hash('sha256', $content) === $artifact->checksum;
    }

    /**
     * Liefert den gespeicherten Inhalt eines verifizierten Artefakts.
     */
    public function read(DocumentArtifact $artifact): string
    {
        $content = Storage::get($artifact->path);
        if (! is_string($content) || hash('sha256', $content) !== $artifact->checksum) {
            throw new RuntimeException('Dokumentartefakt ist nicht mehr integer.');
        }

        return $content;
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
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            default => '',
        };
    }
}
