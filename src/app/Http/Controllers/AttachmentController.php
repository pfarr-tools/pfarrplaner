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

namespace App\Http\Controllers;

use App\Actions\Attachment\AttachmentUpload;
use App\Contracts\Attachment\UpdatesAttachments;
use App\Models\Attachment;
use App\Models\People\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * Class AttachmentController
 */
class AttachmentController extends Controller
{
    /**
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Aktualisiere ein Attachment und gib alle Attachments des zugehörigen Modells zurück.
     */
    public function update(Request $request, int $modelId): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $attachment = Attachment::findOrFail($modelId);
        /** @var array<string, mixed> $input */
        $input = $request->all();
        $rawFiles = is_array($input['attachments'] ?? null) ? $input['attachments'] : [];
        $uploads = [];
        foreach ($rawFiles as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $path = $file->getRealPath();
            if ($path === false) {
                continue;
            }
            $uploads[] = new AttachmentUpload($path, strtolower($file->getClientOriginalExtension()));
        }
        $input['attachments'] = $uploads;
        $attachment = app(UpdatesAttachments::class)->update($user, $attachment, $input);

        /** @var Model&object{attachments: Collection<int, Attachment>} $attachable */
        $attachable = $attachment->attachable;

        return response()->json($attachable->attachments);
    }
}
