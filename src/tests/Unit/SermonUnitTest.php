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

use App\Models\Sermon;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Tests\AbstractSimpleModelUnitTest;

class SermonUnitTest extends AbstractSimpleModelUnitTest
{
    protected string $modelClass = Sermon::class;

    protected bool $hasPolicy = false;

    protected bool $hasFactory = false;

    public function test_sermon_has_services_relationship(): void
    {
        $sermon = Sermon::create(['title' => 'Test Predigt']);
        $this->assertInstanceOf(HasMany::class, $sermon->services());
    }

    public function test_sermon_can_be_created_directly(): void
    {
        $sermon = Sermon::create(['title' => 'Test Predigt', 'reference' => 'Johannes 3,16']);
        $this->assertCount(1, Sermon::all());
        /** @var Sermon $savedSermon Reloaded sermon from the database. */
        $savedSermon = Sermon::first();
        $this->assertEquals('Test Predigt', $savedSermon->title);
    }
}
