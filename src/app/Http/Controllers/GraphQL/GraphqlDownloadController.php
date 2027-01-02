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

namespace App\Http\Controllers\GraphQL;

use App\GraphQL\Support\DocumentDownloadException;
use App\GraphQL\Support\GraphqlAuditLogger;
use App\Http\Controllers\Controller;
use App\Services\DocumentArtifactService;
use App\Services\DocumentDownloadService;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Löst opake, kurzlebige Downloadlinks ein und streamt private Dateien sicher aus.
 */
final class GraphqlDownloadController extends Controller
{
    /**
     * Erzeugt den Download-Controller mit Download- und Auditdienst.
     */
    public function __construct(
        private readonly DocumentDownloadService $downloads,
        private readonly DocumentArtifactService $artifacts,
        private readonly GraphqlAuditLogger $audit,
    ) {}

    /**
     * Prüft Link, Kontext und Rechte und liefert die Datei als privaten Stream aus.
     */
    public function download(Request $request, string $token): Response
    {
        if (config('graphql.downloads.require_https', true) === true && ! $request->secure()) {
            $this->audit->downloadRejected(null, null, 'insecure_transport', 403);

            return $this->rejectionResponse(403, 'insecure_transport', 'Downloadlinks erfordern HTTPS.');
        }
        try {
            $target = $this->downloads->redeem($token, $request->bearerToken());
        } catch (DocumentDownloadException $exception) {
            return $this->rejectionResponse($exception->status, $exception->reason, $exception->getMessage());
        }
        try {
            $stream = $this->artifacts->openVerifiedStream($target->artifact);
        } catch (RuntimeException) {
            $this->audit->downloadRejected(
                $target->auth,
                $target->artifact,
                'integrity_failed',
                409,
                $target->grant,
            );

            return $this->rejectionResponse(409, 'integrity_failed', 'Die Datei ist nicht mehr integer.');
        }
        $this->downloads->completeRedeem($target);
        $artifact = $target->artifact;
        $filename = $this->artifacts->downloadFilename($artifact);
        $headers = [
            'Content-Type' => $artifact->mime_type,
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Content-Length' => (string) $artifact->size,
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ];

        return new StreamedResponse(static function () use ($stream): void {
            while (! feof($stream)) {
                $chunk = fread($stream, 8192);
                if ($chunk === false || $chunk === '') {
                    continue;
                }
                echo $chunk;
            }
            fclose($stream);
        }, 200, $headers);
    }

    /**
     * Erzeugt eine nicht cachebare Fehlerantwort ohne Link- oder Tokenwerte.
     */
    private function rejectionResponse(int $status, string $reason, string $message): Response
    {
        return new Response($message, $status, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'X-Download-Rejection' => $reason,
        ]);
    }
}
