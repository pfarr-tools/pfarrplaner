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

namespace App\CalDAV\Data;

/**
 * Eine einzelne Response innerhalb eines DAV-Multistatus.
 */
final readonly class DavResponseEntry
{
    /**
     * @param  list<DavProperty>  $properties  Erfolgreich gelieferte Eigenschaften.
     * @param  list<DavPropertyName>  $notFoundProperties  Nicht gefundene Eigenschaften.
     */
    public function __construct(
        public string $href,
        public array $properties = [],
        public array $notFoundProperties = [],
        public ?int $status = null,
    ) {}

    /**
     * Erzeugt eine reine Statusantwort ohne Eigenschaften.
     */
    public static function status(string $href, int $status): self
    {
        return new self($href, [], [], $status);
    }
}
