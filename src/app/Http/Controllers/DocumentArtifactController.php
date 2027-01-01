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

namespace App\Http\Controllers;

use App\Models\DocumentArtifact;
use App\Services\DocumentArtifactService;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Stellt autorisierte und integritätsgeprüfte Dokumentartefakte zum Download bereit.
 */
class DocumentArtifactController extends Controller
{
    /**
     * Beschränkt alle Artefakt-Downloads auf angemeldete Benutzer.
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Lädt ein Artefakt nach Autorisierung und Prüfsummenkontrolle herunter.
     *
     * @throws HttpException Bei fehlender Integrität.
     */
    public function download(DocumentArtifact $artifact, DocumentArtifactService $artifacts): Response
    {
        $this->authorize('view', $artifact);
        try {
            $content = $artifacts->read($artifact);
        } catch (Throwable) {
            abort(409, 'Das Dokumentartefakt ist nicht mehr integer.');
        }

        return response($content, 200, [
            'Content-Type' => $artifact->mime_type,
            'Content-Disposition' => 'attachment; filename="'.$artifacts->downloadFilename($artifact).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
