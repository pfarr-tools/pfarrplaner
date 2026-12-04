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

namespace App\Attachments\Baptism;

use App\Attachments\AbstractAttachment;
use App\Models\Rites\Baptism;
use App\Services\FileNameService;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Gemeinsame Basis für Attachments zu einer Taufe.
 *
 * Hält den Taufdatensatz und bildet den Dateinamen über den FileNameService mit der festen
 * Dateisignatur für Taufunterlagen. Taufdatum und Kandidatenname des Datensatzes gehen in den
 * Dateinamen ein.
 */
abstract class AbstractBaptismAttachment extends AbstractAttachment
{
    public const FILE_SIGNATURE = '51.1';

    /** @var Baptism */
    protected $baptism;

    /**
     * Initialisiert das Attachment mit dem zugehörigen Taufeintrag.
     *
     * @param  Baptism  $baptism  Taufeintrag, für den die Datei erzeugt wird.
     */
    public function __construct(Baptism $baptism)
    {
        $this->baptism = $baptism;
    }

    /**
     * Erzeugt ein Attachment aus der ID eines Taufeintrags.
     *
     * @param  int|string  $id  ID des Taufeintrags.
     * @return static Attachment für den gefundenen Taufeintrag.
     *
     * @throws ModelNotFoundException Wenn kein Taufeintrag mit der ID existiert.
     */
    public static function fromId($id)
    {
        return new (get_called_class())(Baptism::findOrFail($id));
    }

    /**
     * Bildet den Dateinamen aus Titel, Endung, Signatur, Taufdatum und Kandidatenname.
     *
     * @return string Dateiname des Attachments.
     */
    public function getFileName()
    {
        /** @var string|null $candidateName */
        $candidateName = $this->baptism->candidate_name;

        return FileNameService::make(
            static::$fileTitle ?: static::$title,
            static::$extension,
            self::FILE_SIGNATURE,
            $this->baptism->service->date ?? now(),
            false,
            $candidateName
        );
    }
}
