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

namespace Tests\Unit;

use App\Models\Seating\SeatingSection;
use App\Services\RoleService;
use Tests\AbstractModelUnitTest;

class SeatingSectionUnitTest extends AbstractModelUnitTest
{
    /**
     * Modellklasse, deren Verträge und Routen dieser Test prüft.
     *
     * @var class-string<SeatingSection>
     */
    protected $modelClass = SeatingSection::class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testUser->assignRole(RoleService::ROLE_SUPER_ADMIN);
    }
}
