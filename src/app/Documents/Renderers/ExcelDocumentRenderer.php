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
use App\Support\SpreadsheetFormulaSanitizer;
use Closure;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use RuntimeException;

/**
 * Spezialisierter Renderer für Excel-Arbeitsmappen (XLSX).
 */
class ExcelDocumentRenderer implements DocumentRenderer
{
    /**
     * Erzeugt den XLSX-Renderer mit optionaler Arbeitsmappenfabrik.
     *
     * @param  Closure|null  $builder  Optionale Funktion, die aus Daten eine Spreadsheet-Instanz baut.
     */
    public function __construct(private readonly ?Closure $builder = null) {}

    /**
     * Liefert den Artefakttyp.
     */
    public function kind(): string
    {
        return 'xlsx';
    }

    /**
     * Liefert den MIME-Typ.
     */
    public function mimeType(): string
    {
        return 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    }

    /**
     * Rendert die Daten als XLSX-Bytes.
     *
     * @param  array<string, mixed>  $data  Vom Provider gelieferte Daten.
     *
     * @throws RuntimeException Wenn die Arbeitsmappe nicht geschrieben werden kann.
     */
    public function render(array $data): string
    {
        $spreadsheet = $this->builder !== null ? ($this->builder)($data) : $this->defaultSpreadsheet($data);
        if (! $spreadsheet instanceof Spreadsheet) {
            throw new RuntimeException('Excel-Renderfunktion lieferte keine gültige Arbeitsmappe.');
        }
        $tempFile = tempnam(sys_get_temp_dir(), 'pfarrplaner-xlsx-');
        if ($tempFile === false) {
            throw new RuntimeException('Temporäre XLSX-Datei konnte nicht erstellt werden.');
        }
        try {
            IOFactory::createWriter($spreadsheet, 'Xlsx')->save($tempFile);
            $content = file_get_contents($tempFile);
            if ($content === false) {
                throw new RuntimeException('XLSX-Inhalt konnte nicht gelesen werden.');
            }

            return $content;
        } finally {
            if (is_file($tempFile)) {
                unlink($tempFile);
            }
        }
    }

    /**
     * Erzeugt eine Arbeitsmappe aus optionalen Kopfzeilen und Zeilen der Eingabedaten.
     *
     * @param  array<string, mixed>  $data  Dokumentdaten mit `headers` und/oder `rows`.
     */
    private function defaultSpreadsheet(array $data): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $rows = [];
        $headers = $data['headers'] ?? null;
        if (is_array($headers)) {
            $rows[] = array_map(
                static fn (mixed $value): mixed => SpreadsheetFormulaSanitizer::escapeFormulaInCell($value),
                array_values($headers),
            );
        }
        $dataRows = $data['rows'] ?? null;
        if (is_array($dataRows)) {
            foreach ($dataRows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $rows[] = array_map(
                    static fn (mixed $value): mixed => SpreadsheetFormulaSanitizer::escapeFormulaInCell($value),
                    array_values($row),
                );
            }
        }
        if ($rows !== []) {
            $sheet->fromArray($rows, null, 'A1', true);
        }

        return $spreadsheet;
    }
}
