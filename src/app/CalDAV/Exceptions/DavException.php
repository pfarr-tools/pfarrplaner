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

namespace App\CalDAV\Exceptions;

use RuntimeException;

/**
 * Fachliche Ausnahme mit HTTP-Status und optionaler DAV-Fehlerbedingung.
 */
class DavException extends RuntimeException
{
    /**
     * @param  array<string, string>  $headers  Zusätzliche HTTP-Header.
     */
    public function __construct(
        public readonly int $status,
        public readonly ?string $condition = null,
        string $message = '',
        public readonly array $headers = [],
    ) {
        parent::__construct($message !== '' ? $message : 'DAV-Anfrage konnte nicht verarbeitet werden.');
    }
}
