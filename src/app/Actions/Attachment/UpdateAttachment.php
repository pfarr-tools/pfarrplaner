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

namespace App\Actions\Attachment;

use App\Actions\AbstractUpdateAction;
use App\Contracts\Attachment\UpdatesAttachments;
use App\Events\Models\Attachment\UpdatedAttachment;
use App\Models\Attachment;
use App\Models\People\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Ersetzt die Datei eines Anhangs durch einen neu hochgeladenen Dateiinhalt.
 *
 * Nach der Autorisierung werden die Uploads im Objektspeicher abgelegt, die
 * bisherige Datei gelöscht und ein UpdatedAttachment-Ereignis ausgelöst. Ein
 * angegebener Zuschnitt wird in den Dateinamen aufgenommen.
 */
class UpdateAttachment extends AbstractUpdateAction implements UpdatesAttachments
{
    /**
     * Gibt keine eigene Zielroute zurück.
     *
     * Die Weiterleitung erfolgt über den Kontext, in dem der Anhang bearbeitet
     * wurde.
     */
    public function redirectTo(): string
    {
        return '';
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, Attachment $attachment, array $input): Attachment
    {
        Gate::forUser($user)->authorize('update', $attachment);

        /** @var array<int, mixed> $files */
        $files = $input['attachments'] ?? [];
        /** @var string|null $cut */
        $cut = $input['cut'] ?? null;

        foreach ($files as $file) {
            if (! ($file instanceof UploadedFile)) {
                continue;
            }

            if ($cut !== null && $cut !== '') {
                $path = $file->storeAs(
                    'attachments',
                    'zuschnitt-'.($attachment->attachable_id ?? 0).'-'.$cut.'.'.$file->getClientOriginalExtension()
                );
            } else {
                $path = $file->storeAs('attachments', Str::random(32).'.'.$file->getClientOriginalExtension());
            }

            if (($attachment->file !== $path) && Storage::exists($attachment->file)) {
                Storage::delete($attachment->file);
            }

            $attachment->update([
                'file' => $path,
                'cut' => $cut,
            ]);
        }

        $attachment->refresh();
        UpdatedAttachment::dispatch($user, $attachment);
        $this->messages = ['success' => 'Die Datei wurde aktualisiert.'];

        return $attachment;
    }
}
