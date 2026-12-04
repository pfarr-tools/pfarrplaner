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

use App\Models\People\Team;
use App\Models\Places\City;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Tests\AbstractModelUnitTest;

class TeamUnitTest extends AbstractModelUnitTest
{
    /** @var class-string<Team> Model class exercised by this test. */
    protected $modelClass = Team::class;

    private City $city;

    protected function setUp(): void
    {
        parent::setUp();
        $this->city = City::factory()->create();
        $this->testUser->cities()->attach($this->city->id, ['permission' => 'w']);
    }

    /**
     * Build a team factory that is assigned to the test city.
     *
     * @return Factory<Team> Factory producing teams in the prepared city.
     */
    protected function factory(): Factory
    {
        return Team::factory()->state(['city_id' => $this->city->id]);
    }

    public function test_team_has_city_relationship(): void
    {
        $team = Team::factory()->create();
        $this->assertInstanceOf(BelongsTo::class, $team->city());
    }

    public function test_team_has_users_relationship(): void
    {
        $team = Team::factory()->create();
        $this->assertInstanceOf(BelongsToMany::class, $team->users());
    }

    public function test_team_can_be_created_via_factory(): void
    {
        $team = Team::factory()->create();
        $this->assertCount(1, Team::all());
        $this->assertNotEmpty($team->name);
    }
}
