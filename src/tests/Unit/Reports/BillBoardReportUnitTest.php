<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

namespace Tests\Unit\Reports;

use App\Models\Places\City;
use App\Reports\BillBoardReport;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

/** Check billboard headings without rendering a Word document. */
class BillBoardReportUnitTest extends TestCase
{
    /** A configured official name takes precedence over the generated fallback. */
    public function test_uses_official_name(): void
    {
        $city = new City([
            'name' => 'Musterstadt',
            'official_name' => 'Johanneskirchengemeinde Musterstadt',
        ]);

        $this->assertSame('Johanneskirchengemeinde Musterstadt', $this->cityTitle($city));
    }

    /** A city without an official name keeps the conventional heading. */
    public function test_falls_back_to_generated_name(): void
    {
        $this->assertSame(
            'Evangelische Kirchengemeinde Musterstadt',
            $this->cityTitle(new City(['name' => 'Musterstadt']))
        );
    }

    /**
     * Invoke the protected title resolution without constructing a Word document.
     *
     * @param  City  $city  City whose heading is resolved.
     * @return string Resolved billboard heading.
     */
    private function cityTitle(City $city): string
    {
        $report = (new ReflectionClass(BillBoardReport::class))->newInstanceWithoutConstructor();
        $title = (new ReflectionMethod($report, 'getCityTitle'))->invoke($report, $city);
        self::assertIsString($title);

        return $title;
    }
}
