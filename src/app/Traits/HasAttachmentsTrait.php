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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Storage;

/**
 * Trait HasAttachmentsTrait
 */
trait HasAttachmentsTrait
{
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
     * @return mixed
     */
    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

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
