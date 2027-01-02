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

namespace App\GraphQL\Support;

use RuntimeException;

/**
 * Sichere Ablehnung eines signierten Dateidownloads mit HTTP-Status und Auditgrund.
 */
final class DocumentDownloadException extends RuntimeException
{
    /**
     * Erzeugt die Download-Ablehnung.
     *
     * @param  string  $reason  Stabiler Auditgrund ohne sensible Daten.
     */
    public function __construct(
        public readonly int $status,
        public readonly string $reason,
        string $message = 'Der Downloadlink ist ungültig oder nicht mehr gültig.',
    ) {
        parent::__construct($message);
    }
}
