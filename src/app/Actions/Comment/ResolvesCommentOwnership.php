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

namespace App\Actions\Comment;

use App\Support\MorphMap;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Ermittelt das Modell, auf das sich ein Kommentar bezieht.
 *
 * Das Trait wird von Kommentaraktionen verwendet, um die Berechtigungsprüfung
 * gegen den Besitzer des kommentierten Eintrags durchzuführen.
 */
trait ResolvesCommentOwnership
{
    /**
     * Ermittelt das kommentierte Modell und bricht bei unbekanntem Typ oder Datensatz ab.
     *      *
     *      * @param  string  $commentableType  Klassenname des kommentierten Modells.
     *      * @param  int  $commentableId  Kennung des kommentierten Datensatzes.
     *      * @return mixed Gefundenes Eloquent-Modell.
     *      *
     *      * @throws ModelNotFoundException Wenn der Datensatz fehlt.
     */
    protected function resolveOwner(string $commentableType, int $commentableId): mixed
    {
        $modelClass = MorphMap::modelClass($commentableType);
        if ($modelClass === null && class_exists($commentableType) && is_subclass_of($commentableType, Model::class)) {
            /** @var class-string<Model> $commentableType */
            $modelClass = $commentableType;
        }
        abort_if($modelClass === null, 404);

        /** @var Model $model */
        $model = app($modelClass);

        return $model->newQuery()->findOrFail($commentableId);
    }
}
