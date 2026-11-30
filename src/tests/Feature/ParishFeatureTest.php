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

use App\Models\Parish;
use App\Models\Places\City;
use App\Services\RoleService;
use Illuminate\Database\Eloquent\Factories\Factory;
use Tests\AbstractModelFeatureTest;

class ParishFeatureTest extends AbstractModelFeatureTest
{
    protected $modelClass = Parish::class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testUser->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $this->testUser->assignRole(RoleService::ROLE_ADMIN);
    }

    /**
     * Build a parish factory bound to an existing city.
     *
     * @return Factory<Parish>
     */
    protected function factory(): object
    {
        $city = City::factory()->create();

        return Parish::factory()->state([
            'city_id' => $city->id,
        ]);
    }

    /**
     * Redirect to the city editor that owns the parish.
     *
     * @param  Parish|null  $model  Parish created or updated by the action.
     */
    protected function getActionRedirectUrl($model = null): string
    {
        self::assertInstanceOf(Parish::class, $model);
        $cityId = $model->getAttribute('city_id');
        self::assertIsInt($cityId);

        return route('admin.city.edit', ['modelId' => $cityId, 'tab' => 'parishes']);
    }
}
