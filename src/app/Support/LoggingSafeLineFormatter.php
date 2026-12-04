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

namespace App\Support;

use Monolog\Formatter\LineFormatter;

/**
 * Zeilenformatter, der alle Protokollwerte zentral normalisiert.
 *
 * Der Laravel-Standardformatter erlaubt Inline-Zeilenumbrüche und gibt escapte
 * Zeilenumbrüche aus Kontextwerten beim JSON-Format wieder als echte Zeilen aus.
 * Dieser Formatter deaktiviert Inline-Zeilenumbrüche und Stacktraces, normalisiert
 * skalare Werte und verlässt sich bei strukturierten Werten auf Monologs
 * JSON-Kodierung, die Zeilentrenner bereits einfach maskiert.
 */
final class LoggingSafeLineFormatter extends LineFormatter
{
    /** Erzeugt einen Formatter ohne Inline-Zeilenumbrüche und ohne Stacktraces. */
    public function __construct()
    {
        parent::__construct(null, 'Y-m-d H:i:s', false, true, false);
    }

    /**
     * Normalisiert skalare Werte und übergibt sie an die Ausgabe von Monolog.
     *
     * Arrays und Objekte gibt Monolog als JSON aus; json_encode maskiert deren
     * Zeilentrenner bereits zu \r\n beziehungsweise \u2028. Eine vorherige
     * Normalisierung würde diese Backslashes ein zweites Mal maskieren. Für
     * skalare Werte bleibt die Normalisierung erhalten, weil sie direkt in die
     * Protokollzeile geschrieben werden.
     *
     * @param  mixed  $value  Nachricht-, Kontext- oder Extra-Wert
     * @return string Darstellung ohne echte Zeilentrenner innerhalb des Werts
     */
    public function stringify($value): string
    {
        if (is_array($value) || is_object($value)) {
            return parent::stringify($value);
        }

        return parent::stringify(LoggingValueNormalizer::normalize($value));
    }
}
