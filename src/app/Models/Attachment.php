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

namespace App\Models;

use App\Support\MorphMap;
use App\Traits\HasAttributeLabels;
use Database\Factories\AttachmentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Storage;

/**
 * Class Attachment
 */
class Attachment extends Model
{
    use HasAttributeLabels;

    /** @use HasFactory<AttachmentFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = ['title', 'file', 'attachable_id', 'attachable_type', 'cut'];

    protected $appends = ['size', 'mimeType', 'icon', 'extension', 'hasFile', 'errorMessage'];

    /**
     * Speichert den Morph-Typ kanonisch als stabilen Alias.
     *
     * @param  mixed  $value  Alias, FQCN oder historischer Klassenname.
     */
    public function setAttachableTypeAttribute(mixed $value): void
    {
        $this->attributes['attachable_type'] = is_string($value) ? MorphMap::normalizeType($value) : $value;
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Ermittelt das zu einem Anhang gehörende Modell auch bei gelöschten Einträgen.
     *
     * Anders als die gewöhnliche polymorphe Beziehung berücksichtigt die Methode
     * Modelle mit SoftDeletes und gibt null zurück, wenn Typ oder Kennung fehlen
     * oder die Zielklasse nicht vorhanden ist.
     *
     * @return Model|null Zugehöriges Modell einschließlich gelöschter Datensätze.
     */
    public function resolveAttachableIncludingTrashed(): ?Model
    {
        $attachableType = $this->attachable_type;
        $attachableId = $this->attachable_id;
        if (! is_string($attachableType) || $attachableType === '' || $attachableId === null || $attachableId === 0) {
            return null;
        }

        $modelClass = MorphMap::modelClass($attachableType);
        if ($modelClass === null && class_exists($attachableType) && is_subclass_of($attachableType, Model::class)) {
            /** @var class-string<Model> $attachableType */
            $modelClass = $attachableType;
        }
        if ($modelClass === null) {
            return null;
        }

        $query = $modelClass::query();
        if (in_array(SoftDeletes::class, class_uses_recursive($modelClass), true)) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        if (! $query instanceof Builder) {
            return null;
        }

        return $query->find($this->attachable_id);
    }

    /**
     * Liefert die Anzeigebezeichnung des Anhangs.
     *
     * @return string Anzeigebezeichnung.
     */
    public function getLabelAttribute(): string
    {
        return (string) ($this->title ?? basename((string) $this->file));
    }

    /**
     * Gibt an, ob eine Datei hinterlegt ist.
     *
     * @return bool Ob eine Datei existiert.
     */
    public function getHasFileAttribute(): bool
    {
        return $this->file !== '' && Storage::exists($this->file);
    }

    /**
     * Liefert die Dateigröße in Bytes.
     *
     * @return int|null Größe oder null ohne Datei.
     */
    public function getSizeAttribute(): ?int
    {
        if (! $this->hasFile) {
            return null;
        }

        return Storage::size($this->file);
    }

    /**
     * Liefert den MIME-Typ der Datei.
     *
     * @return string MIME-Typ oder leerer Text.
     */
    public function getMimeTypeAttribute(): string
    {
        if (! $this->hasFile) {
            return '';
        }

        return Storage::mimeType($this->file) ?: '';
    }

    /**
     * Get correct file icon by mime type
     *
     * @source https://gist.github.com/colemanw/9c9a12aae16a4bfe2678de86b661d922
     */
    public function getIconAttribute(): string
    {
        if (! $this->hasFile) {
            return 'fa-exclamation-triangle';
        }

        $icon_classes = [
            // Media
            'image' => 'fa-file-image',
            'audio' => 'fa-file-audio',
            'video' => 'fa-file-video',
            // Documents
            'application/pdf' => 'fa-file-pdf',
            'application/msword' => 'fa-file-word',
            'application/vnd.ms-word' => 'fa-file-word',
            'application/vnd.oasis.opendocument.text' => 'fa-file-word',
            'application/vnd.openxmlformats-officedocument.wordprocessingml' => 'fa-file-word',
            'application/vnd.ms-excel' => 'fa-file-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml' => 'fa-file-excel',
            'application/vnd.oasis.opendocument.spreadsheet' => 'fa-file-excel',
            'application/vnd.ms-powerpoint' => 'fa-file-powerpoint',
            'application/vnd.openxmlformats-officedocument.presentationml' => 'fa-file-powerpoint',
            'application/vnd.oasis.opendocument.presentation' => 'fa-file-powerpoint',
            'text/plain' => 'fa-file-text',
            'text/html' => 'fa-file-code',
            'application/json' => 'fa-file-code',
            // Archives
            'application/gzip' => 'fa-file-archive',
            'application/zip' => 'fa-file-archive',
        ];
        foreach ($icon_classes as $text => $icon) {
            if (strpos($this->mimeType, $text) === 0) {
                return $icon;
            }
        }

        return 'fa-file';
    }

    /**
     * Liefert die Dateiendung des Anhangs.
     *
     * @return string Dateiendung.
     */
    public function getExtensionAttribute(): string
    {
        return (string) pathinfo((string) $this->file, PATHINFO_EXTENSION);
    }

    /**
     * Liefert eine Fehlermeldung bei fehlerhaftem Upload.
     *
     * @return string|null Fehlermeldung oder null.
     */
    public function getErrorMessageAttribute(): ?string
    {
        if ($this->hasFile) {
            return null;
        }

        return 'Die gespeicherte Datei wurde nicht gefunden.';
    }
}
