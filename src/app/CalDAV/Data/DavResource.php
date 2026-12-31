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

use App\CalDAV\Enums\DavResourceType;

/**
 * Aufgelöste virtuelle CalDAV-Ressource.
 */
final readonly class DavResource
{
    /**
     * Erzeugt eine typisierte Ressource.
     */
    public function __construct(
        public DavResourceType $type,
        public string $path,
        public string $displayName,
        public ?string $principalEmail = null,
        public ?CalendarCollectionData $calendar = null,
        public ?CalendarObjectData $object = null,
    ) {}

    /**
     * Prüft, ob die Ressource eine Collection ist.
     */
    public function isCollection(): bool
    {
        return $this->type !== DavResourceType::OBJECT;
    }
}
