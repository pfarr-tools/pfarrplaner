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
 *
 *
 * Pfarrplaner is based on the Laravel framework (https://laravel.com).
 * This file may contain code created by Laravel's scaffolding functions.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace App\Traits;

use App\Models\Attachment;
use App\Support\LegacyCompatibleMorphMany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Storage;

/**
 * Trait HasAttachmentsTrait
 */
trait HasAttachmentsTrait
{
    /**
     * Registriert die Bereinigung der Anhänge beim endgültigen Löschen eines Modells.
     *
     * Der Callback greift nur für Modelle, die diesen Trait verwenden, und ruft
     * `purgeAttachments()` auf, damit Dateien und Datenbankbezüge verschwinden.
     */
    public static function bootHasAttachmentsTrait(): void
    {
        static::forceDeleted(function (Model $model): void {
            if (! $model instanceof self) {
                return;
            }
            $model->purgeAttachments();
        });
    }

    /**
     * Liefert die Anhänge des Modells inklusive historischer FQCN-Zuordnungen.
     *
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        $instance = $this->newRelatedInstance(Attachment::class);

        return new LegacyCompatibleMorphMany(
            $instance->newQuery(),
            $this,
            $instance->qualifyColumn('attachable_type'),
            $instance->qualifyColumn('attachable_id'),
            $this->getKeyName()
        );
    }

    /**
     * Löscht alle Anhänge des Modells und ihre Dateien im Storage.
     *
     * Eine Datei wird nur entfernt, wenn kein anderer Anhang mehr auf sie verweist.
     * Anschließend werden die Anhangdatensätze gelöscht.
     */
    protected function purgeAttachments(): void
    {
        /** @var Attachment $attachment */
        foreach ($this->attachments()->get() as $attachment) {
            if ($attachment->file !== '' && Attachment::where('file', $attachment->file)->count() === 1) {
                Storage::delete($attachment->file);
            }

            $attachment->delete();
        }
    }
}
