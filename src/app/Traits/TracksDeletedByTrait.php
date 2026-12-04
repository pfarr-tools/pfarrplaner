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

namespace App\Traits;

use App\Models\People\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hält fest, welcher Benutzer einen Datensatz gelöscht hat.
 *
 * Beim Soft-Delete wird die Benutzer-ID in `deleted_by` geschrieben, beim Wiederherstellen
 * wird das Feld wieder geleert. Beim endgültigen Löschen bleibt der Wert unangetastet.
 */
trait TracksDeletedByTrait
{
    /**
     * Registriert die Callbacks für Löschen und Wiederherstellen.
     *
     * Ohne angemeldeten Benutzer oder bei fehlender Authentifizierung wird nichts
     * geschrieben; Änderungen erfolgen direkt ohne Scopes am Modell.
     */
    public static function bootTracksDeletedByTrait(): void
    {
        static::deleted(function (Model $model): void {
            if (method_exists($model, 'isForceDeleting') && (bool) $model->isForceDeleting()) {
                return;
            }

            try {
                $deletedBy = auth()->id();
            } catch (\RuntimeException) {
                return;
            }
            if ($deletedBy === null || $deletedBy === 0 || $deletedBy === '') {
                return;
            }

            $model->setAttribute('deleted_by', $deletedBy);
            $model->newQueryWithoutScopes()
                ->whereKey($model->getKey())
                ->update(['deleted_by' => $deletedBy]);
        });

        static::restored(function (Model $model): void {
            $model->setAttribute('deleted_by', null);
            $model->newQueryWithoutScopes()
                ->whereKey($model->getKey())
                ->update(['deleted_by' => null]);
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }
}
