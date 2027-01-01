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

namespace App\Calendar\Data;

/**
 * Aufgelöster, requestunabhängiger Zugriffskontext für Kalenderabfragen.
 */
final readonly class CalendarAccessContext
{
    /**
     * @param  bool  $authenticated  Ob ein angemeldeter Benutzer agiert.
     * @param  bool  $isAdmin  Ob der Benutzer administrative Einsicht hat.
     * @param  int|null  $userId  Benutzerkennung des Akteurs.
     * @param  list<int|string>  $cityIds  Sichtbare/verwaltete Gemeinden.
     * @param  list<string>  $roles  Rollen des Akteurs.
     * @param  list<int|string>  $viewableAbsenceUserIds  Explizit für Abwesenheitsleser freigegebene Konten.
     */
    public function __construct(
        public bool $authenticated = false,
        public bool $isAdmin = false,
        public ?int $userId = null,
        public array $cityIds = [],
        public array $roles = [],
        public array $viewableAbsenceUserIds = [],
    ) {}

    /**
     * Erzeugt den Zugriffskontext eines nicht angemeldeten Gasts.
     */
    public static function guest(): self
    {
        return new self;
    }
}
