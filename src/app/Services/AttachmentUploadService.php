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

use App\Models\Attachment;
use App\Models\AttachmentUploadSession;
use App\Models\Leave\Absence;
use App\Models\People\User;
use App\Models\Rites\Baptism;
use App\Models\Rites\Funeral;
use App\Models\Rites\Wedding;
use App\Models\Service;
use App\Support\MorphMap;
use App\Support\UploadFileValidator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Creates and finalizes resumable attachment uploads. */
class AttachmentUploadService
{
    /** @var list<class-string<Model>> */
    private const TARGETS = [
        Service::class,
        Absence::class,
        Baptism::class,
        Funeral::class,
        Wedding::class,
    ];

    /** Calculate the number of chunks for a byte size. */
    public static function chunkCount(int $size): int
    {
        /** @var int $chunkSize */
        $chunkSize = config('attachments.upload.chunk_size');

        return (int) ceil($size / max(1, $chunkSize));
    }

    /**
     * Startet eine autorisierte Upload-Sitzung für das angegebene Ziel.
     *
     * Neben der Berechtigung werden Maximalgröße, Nutzerkontingent,
     * Dateiendung, MIME-Angabe und Chunk-Anzahl geprüft.
     *
     * @param  array<string, mixed>  $input  Upload-Parameter wie Ziel, Dateiname, Größe und Chunk-Anzahl
     * @return AttachmentUploadSession Neu angelegte Upload-Sitzung
     *
     * @throws ValidationException Wenn eine Upload-Grenze oder ein Dateiformat unzulässig ist
     */
    public function start(User $user, array $input): AttachmentUploadSession
    {
        $targetType = $input['target_type'] ?? '';
        $targetClass = is_string($targetType) ? $this->targetClass($targetType) : null;
        $target = $targetClass !== null ? $targetClass::query()->whereKey($input['target_id'])->firstOrFail() : null;
        if ($target === null) {
            throw ValidationException::withMessages(['target_type' => 'Ungültiges Uploadziel.']);
        }
        Gate::forUser($user)->authorize('update', $target);

        /** @var int|numeric-string $rawSize */
        $rawSize = $input['size'];
        $size = (int) $rawSize;
        /** @var int $maxSize */
        $maxSize = config('attachments.upload.max_size');
        if ($size > $maxSize) {
            throw ValidationException::withMessages(['size' => 'Die Datei ist zu groß für einen Upload.']);
        }
        $this->assertUserQuota($user, $size);
        /** @var int $chunkSize */
        $chunkSize = config('attachments.upload.chunk_size');
        /** @var int|numeric-string $rawTotalChunks */
        $rawTotalChunks = $input['total_chunks'] ?? self::chunkCount($size);
        $totalChunks = (int) $rawTotalChunks;
        if ($totalChunks !== self::chunkCount($size)) {
            throw ValidationException::withMessages(['total_chunks' => 'Die Chunk-Anzahl passt nicht zur Dateigröße.']);
        }

        /** @var string $filename */
        $filename = $input['filename'];
        $mimeType = $input['mime_type'] ?? null;
        if (! is_string($mimeType)) {
            $mimeType = null;
        }
        $filenameError = $this->validator()->filenameError($filename, $mimeType);
        if ($filenameError !== null) {
            throw ValidationException::withMessages(['filename' => $filenameError]);
        }
        /** @var string $title */
        $title = $input['title'];
        /** @var int $expiryMinutes */
        $expiryMinutes = config('attachments.upload.expiry_minutes');

        return AttachmentUploadSession::create([
            'user_id' => $user->id,
            'attachable_type' => $target->getMorphClass(),
            'attachable_id' => $target->getKey(),
            'filename' => basename($filename),
            'mime_type' => $mimeType,
            'size' => $size,
            'chunk_size' => $chunkSize,
            'total_chunks' => $totalChunks,
            'received_chunks' => [],
            'title' => $title,
            'cut' => $input['cut'] ?? null,
            'expires_at' => now()->addMinutes($expiryMinutes),
        ]);
    }

    /** Store one idempotent chunk. */
    public function storeChunk(User $user, AttachmentUploadSession $session, int $index, string $content, ?string $checksum): AttachmentUploadSession
    {
        $this->assertSession($user, $session);
        $this->authorizeTarget($user, $session);
        if ($index < 0 || $index >= $session->total_chunks) {
            throw ValidationException::withMessages(['index' => 'Ungültiger Chunk.']);
        }
        $expectedLength = $index === $session->total_chunks - 1
            ? $session->size - ($index * $session->chunk_size)
            : $session->chunk_size;
        if (strlen($content) !== $expectedLength) {
            throw ValidationException::withMessages(['chunk' => 'Die Chunk-Größe ist ungültig.']);
        }
        if (! is_string($checksum) || $checksum === '' || ! hash_equals(strtolower($checksum), hash('sha256', $content))) {
            throw ValidationException::withMessages(['checksum' => 'Die Chunk-Prüfsumme ist ungültig.']);
        }

        $path = $this->chunkPath($session, $index);
        if (Storage::exists($path) && Storage::get($path) !== $content) {
            throw ValidationException::withMessages(['chunk' => 'Der Chunk wurde bereits mit anderen Daten gespeichert.']);
        }
        Storage::put($path, $content);
        $received = collect($session->received_chunks ?: [])->push($index)->unique()->sort()->values()->all();
        $session->update(['received_chunks' => $received]);

        return $session->refresh();
    }

    /**
     * Schließt eine Sitzung ab und legt einen Anhang an.
     *
     * Vor dem Speichern wird der vollständige Inhalt gegen Dateiendung und
     * MIME-Typ geprüft; ein unpassender Inhalt wird nicht abgelegt.
     *
     * @param  User  $user  Benutzer, dem die Sitzung gehört
     * @param  AttachmentUploadSession  $session  Abzuschließende Upload-Sitzung
     * @return Attachment Neuer oder bereits vorhandener Anhang
     *
     * @throws ValidationException Wenn Dateiinhalt oder Chunks ungültig sind
     */
    public function complete(User $user, AttachmentUploadSession $session): Attachment
    {
        $this->assertOwner($user, $session);
        $this->authorizeTarget($user, $session);
        if ($session->attachment_id !== null) {
            return $session->attachment()->firstOrFail();
        }
        abort_unless($session->expires_at->isFuture(), 404);
        if (count($session->received_chunks ?: []) !== $session->total_chunks) {
            throw ValidationException::withMessages(['chunks' => 'Es fehlen noch Upload-Chunks.']);
        }

        $content = '';
        for ($index = 0; $index < $session->total_chunks; $index++) {
            $content .= Storage::get($this->chunkPath($session, $index)) ?? '';
        }
        abort_unless(strlen($content) === $session->size, 422);
        /** @var string $filename */
        $filename = $session->filename;
        $contentError = $this->validator()->contentError($filename, $content);
        if ($contentError !== null) {
            throw ValidationException::withMessages(['filename' => $contentError]);
        }
        $path = 'attachments/'.Str::random(32).'.'.pathinfo($filename, PATHINFO_EXTENSION);
        Storage::put($path, $content);

        return $this->completeInTransaction(function () use ($user, $session, $path) {
            $lockedSession = AttachmentUploadSession::query()->lockForUpdate()->findOrFail($session->id);
            $this->assertOwner($user, $lockedSession);
            $this->authorizeTarget($user, $lockedSession);
            if ($lockedSession->attachment_id !== null) {
                Storage::delete($path);

                return $lockedSession->attachment()->firstOrFail();
            }
            $rawAttachableType = $lockedSession->attachable_type;
            $attachableType = is_string($rawAttachableType)
                ? (MorphMap::normalizeType($rawAttachableType) ?? $rawAttachableType)
                : '';
            $attachableModelClass = MorphMap::modelClass($attachableType);
            $compatibleTypes = $attachableModelClass !== null
                ? MorphMap::storageValuesForClass($attachableModelClass)
                : [$attachableType];
            if (($lockedSession->cut ?? '') !== '') {
                $oldAttachments = Attachment::query()
                    ->whereIn('attachable_type', $compatibleTypes)
                    ->where('attachable_id', $lockedSession->attachable_id)
                    ->where('cut', $lockedSession->cut)
                    ->get();
                foreach ($oldAttachments as $oldAttachment) {
                    if (Attachment::where('file', $oldAttachment->file)->where('id', '<>', $oldAttachment->id)->doesntExist()) {
                        Storage::delete($oldAttachment->file);
                    }
                    $oldAttachment->delete();
                }
            }
            $attachment = Attachment::create([
                'title' => $lockedSession->title,
                'file' => $path,
                'cut' => $lockedSession->cut,
                'attachable_id' => $lockedSession->attachable_id,
                'attachable_type' => $attachableType,
            ]);
            $lockedSession->update(['attachment_id' => $attachment->id, 'completed_at' => now()]);
            $this->deleteChunks($lockedSession);

            return $attachment;
        });
    }

    /**
     * Prüft, ob die neue Sitzung in das Nutzerkontingent für aktive Uploads passt.
     *
     * @param  User  $user  Benutzer, der die Sitzung anlegt
     * @param  int  $size  Gemeldete Größe der neuen Datei in Bytes
     *
     * @throws ValidationException Wenn das Kontingent überschritten würde
     */
    private function assertUserQuota(User $user, int $size): void
    {
        /** @var int $quota */
        $quota = config('attachments.upload.user_quota');
        /** @var int|float $used */
        $used = AttachmentUploadSession::query()
            ->where('user_id', $user->id)
            ->whereNull('completed_at')
            ->where('expires_at', '>=', now())
            ->sum('size');
        if (((int) $used + $size) > $quota) {
            throw ValidationException::withMessages(['size' => 'Das Nutzerkontingent für Uploads ist überschritten.']);
        }
    }

    /**
     * Erzeugt den Formatprüfer mit den aktuellen Konfigurationsgrenzen.
     *
     * @return UploadFileValidator Prüfer für Endung, MIME-Typ und Archivgrenzen
     */
    private function validator(): UploadFileValidator
    {
        /** @var int $maxUncompressed */
        $maxUncompressed = config('attachments.archives.max_uncompressed_size');
        /** @var int $maxFiles */
        $maxFiles = config('attachments.archives.max_files');
        /** @var int $maxRatio */
        $maxRatio = config('attachments.archives.max_compression_ratio');

        return new UploadFileValidator(maxUncompressed: $maxUncompressed, maxFiles: $maxFiles, maxRatio: $maxRatio);
    }

    /**
     * Run the upload-completion callback inside a single database transaction.
     *
     * @param  callable(): Attachment  $callback  Transaction body.
     * @return Attachment The created or previously completed attachment.
     *
     * @param-immediately-invoked-callable $callback Transaction body executed before this method returns.
     */
    private function completeInTransaction(callable $callback): Attachment
    {
        DB::beginTransaction();

        try {
            $result = $callback();
            DB::commit();

            return $result;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    /** Abort a session and remove temporary chunks. */
    public function abort(User $user, AttachmentUploadSession $session): void
    {
        $this->assertSession($user, $session);
        $this->authorizeTarget($user, $session);
        $this->deleteChunks($session);
        $session->delete();
    }

    /** Return an active session for retrying an interrupted upload. */
    public function status(User $user, AttachmentUploadSession $session): AttachmentUploadSession
    {
        $this->assertSession($user, $session);
        $this->authorizeTarget($user, $session);

        return $session->refresh();
    }

    /** Remove expired sessions and their temporary chunks. */
    public function cleanup(): void
    {
        $expiredSessions = AttachmentUploadSession::where('expires_at', '<', now())->get();
        foreach ($expiredSessions as $session) {
            $this->deleteChunks($session);
            $session->delete();
        }
    }

    /** Assert that an active session belongs to the current user. */
    private function assertSession(User $user, AttachmentUploadSession $session): void
    {
        $this->assertOwner($user, $session);
        abort_unless($session->completed_at === null && $session->expires_at->isFuture(), 404);
    }

    /** Assert that a session belongs to the current user. */
    private function assertOwner(User $user, AttachmentUploadSession $session): void
    {
        abort_unless((int) $session->user_id === (int) $user->id, 404);
    }

    /**
     * Löst einen gespeicherten oder übergebenen Uploadziel-Typ auf.
     *
     * @param  string  $type  Morph-Alias, FQCN oder historischer Klassenname.
     * @return class-string<Model>|null Erlaubte Zielklasse oder null.
     */
    private function targetClass(string $type): ?string
    {
        $targetClass = MorphMap::modelClass($type);
        if ($targetClass === null || ! in_array($targetClass, self::TARGETS, true)) {
            return null;
        }

        return $targetClass;
    }

    /** Return the target model and verify the user's edit permission. */
    private function authorizeTarget(User $user, AttachmentUploadSession $session): Model
    {
        $attachableType = $session->attachable_type;
        if (! is_string($attachableType)) {
            abort(404);
        }
        $targetClass = $this->targetClass($attachableType);
        if ($targetClass === null) {
            abort(404);
        }
        $target = $targetClass::find($session->attachable_id);
        if ($target === null) {
            abort(404);
        }
        Gate::forUser($user)->authorize('update', $target);

        return $target;
    }

    /** Return the temporary storage path for a chunk. */
    private function chunkPath(AttachmentUploadSession $session, int $index): string
    {
        return 'attachment-upload-sessions/'.$session->id.'/'.$index;
    }

    /** Delete all temporary chunks for a session. */
    private function deleteChunks(AttachmentUploadSession $session): void
    {
        Storage::deleteDirectory('attachment-upload-sessions/'.$session->id);
    }
}
