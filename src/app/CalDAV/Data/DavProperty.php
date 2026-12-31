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
 * Typisierter Eigenschaftswert für eine DAV-Response.
 */
final readonly class DavProperty
{
    /**
     * @param  list<string>  $children  Strukturierte Kindangaben je Eigenschaftstyp.
     */
    public function __construct(
        public DavPropertyName $name,
        public string $kind = 'text',
        public string $value = '',
        public array $children = [],
    ) {}

    /**
     * Erzeugt eine Texteigenschaft.
     */
    public static function text(DavPropertyName $name, string|int $value): self
    {
        return new self($name, 'text', (string) $value);
    }

    /**
     * Erzeugt eine Eigenschaft mit einem `DAV:href`-Kind.
     */
    public static function href(DavPropertyName $name, string $href): self
    {
        return new self($name, 'href', $href);
    }

    /**
     * Erzeugt eine Eigenschaft aus leeren strukturierten Kindelementen.
     *
     * @param  list<string>  $children  Kanonische Eigenschaftsschlüssel.
     */
    public static function elements(DavPropertyName $name, array $children): self
    {
        return new self($name, 'elements', '', $children);
    }

    /**
     * Erzeugt eine Eigenschaft mit lesenden Berechtigungen.
     *
     * @param  list<string>  $privileges  Namen der Rechte.
     */
    public static function privileges(DavPropertyName $name, array $privileges): self
    {
        return new self($name, 'privileges', '', $privileges);
    }

    /**
     * Erzeugt eine Liste unterstützter Reports.
     *
     * @param  list<string>  $reports  Kanonische Report-Eigenschaftsschlüssel.
     */
    public static function reports(DavPropertyName $name, array $reports): self
    {
        return new self($name, 'reports', '', $reports);
    }

    /**
     * Erzeugt die unterstützten Kalenderkomponenten.
     *
     * @param  list<string>  $components  Komponentennamen.
     */
    public static function components(DavPropertyName $name, array $components): self
    {
        return new self($name, 'components', '', $components);
    }

    /**
     * Erzeugt eine leere Eigenschaft (insbesondere für `propname`).
     */
    public static function blank(DavPropertyName $name): self
    {
        return new self($name, 'blank');
    }
}
