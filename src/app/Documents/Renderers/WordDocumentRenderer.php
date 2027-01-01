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

namespace App\Documents\Renderers;

use App\Documents\Contracts\DocumentRenderer;
use App\Documents\Word\DefaultWordDocument;
use Closure;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use RuntimeException;

/**
 * Spezialisierter Renderer für Word-Dokumente (DOCX).
 */
class WordDocumentRenderer implements DocumentRenderer
{
    /**
     * Erzeugt den DOCX-Renderer mit optionaler Dokumentfabrik.
     *
     * @param  Closure|null  $builder  Optionale Funktion, die aus Daten ein PhpWord oder DefaultWordDocument baut.
     */
    public function __construct(private readonly ?Closure $builder = null) {}

    /**
     * Liefert den Artefakttyp.
     */
    public function kind(): string
    {
        return 'docx';
    }

    /**
     * Liefert den MIME-Typ.
     */
    public function mimeType(): string
    {
        return 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    }

    /**
     * Rendert die Daten als DOCX-Bytes.
     *
     * @param  array<string, mixed>  $data  Vom Provider gelieferte Daten.
     *
     * @throws RuntimeException Wenn das Dokument nicht erzeugt oder geschrieben werden kann.
     */
    public function render(array $data): string
    {
        $document = $this->builder !== null ? ($this->builder)($data) : $this->defaultDocument($data);
        if ($document instanceof DefaultWordDocument) {
            $phpWord = $document->getPhpWord();
        } elseif ($document instanceof PhpWord) {
            $phpWord = $document;
        } else {
            throw new RuntimeException('Word-Renderfunktion lieferte kein gültiges Dokument.');
        }

        $tempFile = tempnam(sys_get_temp_dir(), 'pfarrplaner-docx-');
        if ($tempFile === false) {
            throw new RuntimeException('Temporäre DOCX-Datei konnte nicht erstellt werden.');
        }
        try {
            IOFactory::createWriter($phpWord, 'Word2007')->save($tempFile);
            $content = file_get_contents($tempFile);
            if ($content === false) {
                throw new RuntimeException('DOCX-Inhalt konnte nicht gelesen werden.');
            }

            return $content;
        } finally {
            if (is_file($tempFile)) {
                unlink($tempFile);
            }
        }
    }

    /**
     * Erzeugt ein einfaches Dokument aus Titel und Text der Eingabedaten.
     *
     * @param  array<string, mixed>  $data  Dokumentdaten.
     */
    private function defaultDocument(array $data): DefaultWordDocument
    {
        $document = new DefaultWordDocument;
        $section = $document->getSection();
        $title = is_scalar($data['title'] ?? null) ? (string) $data['title'] : '';
        $body = is_scalar($data['body'] ?? null) ? (string) $data['body'] : '';
        if ($title !== '') {
            $section->addText($title, ['bold' => true, 'size' => 16]);
        }
        if ($body !== '') {
            $section->addText($body);
        }

        return $document;
    }
}
