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

namespace Tests\Feature;

use App\Models\People\Team;
use App\Models\Places\City;
use App\Services\RoleService;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Tests\AbstractModelFeatureTest;

class TeamFeatureTest extends AbstractModelFeatureTest
{
    /** @var class-string<Team> Modellklasse dieses Feature-Tests. */
    protected $modelClass = Team::class;

    private City $city;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testUser->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $this->city = City::factory()->create();
        $this->testUser->cities()->attach($this->city->id, ['permission' => 'w']);
    }

    /**
     * Erzeugt Teams mit der für den Test angelegten Stadt.
     *
     * @return Factory<Model> Factory für Teams dieser Stadt.
     */
    protected function factory(): Factory
    {
        /** @var Factory<Model> $factory Für die Teststadt vorbereitete Team-Factory. */
        $factory = Team::factory()->state(['city_id' => $this->city->id]);

        return $factory;
    }

    /** Die Team-Listenansicht wird im City-Editor geprüft und ist hier übersprungen. */
    public function test_index_view_works(): void
    {
        $this->markTestSkipped('Teams werden im City-Editor als Tab verwaltet.');
    }
}
