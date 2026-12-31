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

namespace App\Documents;

use App\Documents\Contracts\DocumentDataProvider;
use App\Documents\Contracts\DocumentRenderer;
use App\Models\DocumentArtifact;
use App\Services\DocumentArtifactService;

/**
 * Führt Datenprovider und spezialisierte Renderer in unveränderliche Artefakte über.
 */
class DocumentPipelineService
{
    /**
     * Erzeugt den Pipeline-Dienst mit der Artefaktablage.
     */
    public function __construct(private readonly DocumentArtifactService $artifacts) {}

    /**
     * Rendert die Daten eines Providers und speichert das Ergebnis mit Snapshot.
     *
     * @param  array<string, mixed>  $parameters  Filter-/Selektionsparameter.
     */
    public function render(
        DocumentDataProvider $provider,
        DocumentRenderer $renderer,
        array $parameters = [],
        ?string $ownerType = null,
        ?string $ownerId = null,
        ?int $createdBy = null,
    ): DocumentArtifact {
        $data = $provider->provide($parameters);
        $content = $renderer->render($data);
        $snapshot = [
            'provider' => $provider->key(),
            'renderer' => $renderer::class,
            'parameters' => $parameters,
            'data' => $data,
        ];

        return $this->artifacts->store(
            $content,
            $renderer->kind(),
            $renderer->mimeType(),
            $snapshot,
            $ownerType,
            $ownerId,
            $createdBy,
        );
    }
}
