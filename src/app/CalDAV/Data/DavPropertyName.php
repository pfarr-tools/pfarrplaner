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
 * Typisierter Name einer WebDAV-/CalDAV-Eigenschaft.
 */
final readonly class DavPropertyName
{
    /**
     * Erzeugt einen Eigenschaftsnamen aus Namespace und lokalem Namen.
     */
    public function __construct(
        public string $namespace,
        public string $localName,
    ) {}

    /**
     * Liefert den kanonischen Schlüssel `{namespace}localName`.
     */
    public function key(): string
    {
        return '{'.$this->namespace.'}'.$this->localName;
    }

    /**
     * Parst einen kanonischen Eigenschaftsschlüssel.
     */
    public static function fromKey(string $key): self
    {
        if (! str_starts_with($key, '{')) {
            return new self(DavNamespaces::DAV, $key);
        }
        $end = strpos($key, '}');
        if ($end === false) {
            return new self(DavNamespaces::DAV, $key);
        }

        return new self(substr($key, 1, $end - 1), substr($key, $end + 1));
    }
}
