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

namespace App\Services;

/**
 * Erzeugt QR-Codes über node-qrcode mit denselben Einstellungen wie die KonfiApp.
 *
 * Der Dienst baut den Aufruf mit maskierten Dateipfaden und schreibt das
 * Ergebnis in eine temporäre Datei. Standardmäßig entsteht eine skalierbare
 * SVG-Datei; für Word-Dokumente kann eine PNG-Datei erzeugt werden. Der Aufruf
 * setzt ein installiertes Node.js und das npm-Paket qrcode voraus.
 */
class QRService
{
    /** @var string Skalierbare Standardausgabe. */
    public const FORMAT_SVG = 'svg';

    /** @var string Rasterausgabe für Formate ohne SVG-Unterstützung. */
    public const FORMAT_PNG = 'png';

    /**
     * Build the node-qrcode command for a payload file.
     *
     * Der Payload bleibt in einer Datei, damit Sonderzeichen nicht über die
     * Shell übergeben werden müssen. Das Skript entfernt abschließende
     * Zeilenumbrüche selbst.
     *
     * @param  string  $file  Output path including the target extension.
     * @param  string  $payloadFile  Input payload path.
     * @param  string  $format  Output format, either svg or png.
     * @return string node-qrcode command.
     */
    public static function buildCommand(string $file, string $payloadFile, string $format = self::FORMAT_SVG): string
    {
        return 'node '.escapeshellarg(base_path('scripts/generate-qr.mjs'))
            .' '.escapeshellarg($format)
            .' '.escapeshellarg($file)
            .' '.escapeshellarg($payloadFile);
    }

    /**
     * Generate a QR code file for a value.
     *
     * @param  string  $value  QR code payload.
     * @param  string  $format  Output format, either svg or png.
     * @return string Temporary file path.
     */
    public static function generate($value, string $format = self::FORMAT_SVG): string
    {
        $extension = $format === self::FORMAT_PNG ? self::FORMAT_PNG : self::FORMAT_SVG;
        $file = sys_get_temp_dir().'/pfp-qr-'.bin2hex(random_bytes(8)).'.'.$extension;

        $tmp = tempnam(sys_get_temp_dir(), 'pfp-qr-payload-');
        file_put_contents($tmp, rtrim((string) $value, "\r\n"));

        $command = self::buildCommand($file, $tmp, $extension);

        exec($command, $out, $code);
        @unlink($tmp);

        if ($code !== 0) {
            throw new \RuntimeException("QR generation failed with exit code $code");
        }

        return $file;
    }
}
