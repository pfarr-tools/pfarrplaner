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
use RuntimeException;

/**
 * Spezialisierter Renderer für CSV-Dateien.
 */
class CsvDocumentRenderer implements DocumentRenderer
{
    /**
     * Erzeugt den CSV-Renderer mit optionaler Renderfunktion.
     *
     * @param  Closure|null  $renderer  Optionale Funktion für bereits vorbereitete CSV-Bytes.
     */
    public function __construct(private readonly ?Closure $renderer = null) {}

    /**
     * Liefert den Artefakttyp.
     */
    public function kind(): string
    {
        return 'csv';
    }

    /**
     * Liefert den MIME-Typ.
     */
    public function mimeType(): string
    {
        return 'text/csv';
    }

    /**
     * Rendert Kopfzeilen und Zeilen als CSV-Bytes.
     *
     * @param  array<string, mixed>  $data  Dokumentdaten mit `headers` und/oder `rows`.
     *
     * @throws RuntimeException Wenn der temporäre CSV-Stream nicht nutzbar ist.
     */
    public function render(array $data): string
    {
        if ($this->renderer !== null) {
            $content = ($this->renderer)($data);
            if (! is_string($content)) {
                throw new RuntimeException('CSV-Renderfunktion lieferte keinen gültigen Inhalt.');
            }

            return $content;
        }
        $handle = fopen('php://temp', 'w+');
        if ($handle === false) {
            throw new RuntimeException('Temporärer CSV-Stream konnte nicht geöffnet werden.');
        }
        try {
            $headers = $data['headers'] ?? null;
            if (is_array($headers)) {
                fputcsv($handle, $this->sanitizeRow($headers));
            }
            $rows = $data['rows'] ?? null;
            if (is_array($rows)) {
                foreach ($rows as $row) {
                    if (is_array($row)) {
                        fputcsv($handle, $this->sanitizeRow($row));
                    }
                }
            }
            rewind($handle);
            $content = stream_get_contents($handle);
            if ($content === false) {
                throw new RuntimeException('CSV-Inhalt konnte nicht gelesen werden.');
            }

            return $content;
        } finally {
            fclose($handle);
        }
    }

    /**
     * Bereinigt eine Zeile gegen Tabellenformel-Injektion und normalisiert sie auf Textwerte.
     *
     * @param  array<array-key, mixed>  $row  Rohzeile.
     * @return list<string> Bereinigte Zeilenwerte.
     */
    private function sanitizeRow(array $row): array
    {
        return array_map(
            static function (mixed $value): string {
                $scalar = is_scalar($value) && ! is_bool($value)
                    ? $value
                    : (is_bool($value) ? ($value ? '1' : '0') : '');
                $escaped = SpreadsheetFormulaSanitizer::escapeFormulaInScalarCell($scalar);

                return $escaped === null ? '' : (string) $escaped;
            },
            array_values($row),
        );
    }
}
