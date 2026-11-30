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

namespace Tests\Unit\Liturgy;

use App\Documents\Word\FoldedFlyerWordDocument;
use App\Liturgy\LiturgySheets\SermonHandoutLiturgySheet;
use App\Models\Places\City;
use App\Models\Service;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\Element\Text;
use PhpOffice\PhpWord\Element\TextRun;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use ReflectionProperty;
use Tests\TestCase;

/** Check the generated contact column without downloading or publishing a document. */
class SermonHandoutLiturgySheetUnitTest extends TestCase
{
    /**
     * Render the city label once, using the configured official name when present.
     *
     * @param  string|null  $officialName  Configured official city name, if any.
     * @param  string  $expected  Expected single label in the contact cell.
     */
    #[DataProvider('cityNames')]
    public function test_contact_column_uses_one_city_label(?string $officialName, string $expected): void
    {
        $this->assertSame([$expected], $this->renderContactTexts($officialName));
    }

    /** @return array<string, array{string|null, string}> City name variants and their expected label. */
    public static function cityNames(): array
    {
        return [
            'without official name' => [null, 'Kirchengemeinde Teststadt'],
            'conventional official name' => ['Evangelische Kirchengemeinde Teststadt', 'Kirchengemeinde Teststadt'],
            'individual official name' => ['Johanneskirchengemeinde Teststadt', 'Johanneskirchengemeinde Teststadt'],
        ];
    }

    /**
     * Render the contact column for a city without pastors.
     *
     * @param  string|null  $officialName  Configured official city name, if any.
     * @return list<string> Text elements in the rendered contact cell.
     */
    private function renderContactTexts(?string $officialName): array
    {
        $service = new Service;
        $service->setRelation('city', new City(['name' => 'Teststadt', 'official_name' => $officialName]));
        $service->setRelation('pastors', new Collection);
        $sheet = new SermonHandoutLiturgySheet;
        (new ReflectionProperty($sheet, 'service'))->setValue($sheet, $service);
        $document = new FoldedFlyerWordDocument;

        $originalBasePath = base_path();
        $testResourcePath = sys_get_temp_dir().'/handout-resources-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($testResourcePath.'/resources/img/logo');
        file_put_contents($testResourcePath.'/resources/img/logo/ELKW.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aG1cAAAAASUVORK5CYII=', true));
        $this->app->setBasePath($testResourcePath);
        try {
            (new ReflectionMethod($sheet, 'renderColumn2'))->invoke($sheet, $document);
        } finally {
            $this->app->setBasePath($originalBasePath);
            File::deleteDirectory($testResourcePath);
        }

        $table = $document->getSection()->getElements()[0];
        self::assertInstanceOf(Table::class, $table);
        $row = $table->getRows()[1];
        $cell = $row->getCells()[0];
        $run = $cell->getElements()[0];
        self::assertInstanceOf(TextRun::class, $run);
        $texts = [];
        foreach ($run->getElements() as $element) {
            if ($element instanceof Text && is_string($element->getText())) {
                $texts[] = $element->getText();
            }
        }

        return $texts;
    }
}
