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

use App\Models\Parish;
use App\Services\RoleService;
use Tests\AbstractModelUnitTest;

class ParishUnitTest extends AbstractModelUnitTest
{
    /** @var class-string<Parish> Model class exercised by this test. */
    protected $modelClass = Parish::class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testUser->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $this->testUser->assignRole(RoleService::ROLE_ADMIN);
    }
}
