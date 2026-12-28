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

namespace Tests\Unit\Models;

use App\Models\Service;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * Verifies formatting of service dates for log and command output.
 */
class ServiceFormatTimeUnitTest extends TestCase
{
    /**
     * Carbon ISO tokens are rendered in Europe/Berlin without duplicated characters.
     */
    public function test_format_time_renders_iso_tokens_in_berlin_timezone(): void
    {
        $service = new Service([
            'date' => Carbon::parse('2027-01-01 17:01:00', 'UTC'),
        ]);

        $this->assertSame('2027-01-01 18:01', $service->formatTime('YYYY-MM-DD HH:mm'));
    }
}
