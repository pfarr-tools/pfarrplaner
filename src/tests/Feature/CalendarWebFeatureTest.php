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

use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\LiturgyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Feature coverage for the authenticated calendar overview page. */
class CalendarWebFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** Prepare local liturgy data so the calendar request never calls the remote calendar service. */
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        Storage::put('liturgy/'.now()->year.'.json', json_encode(['Tage' => []], JSON_THROW_ON_ERROR));

        $calendars = new \ReflectionProperty(LiturgyService::class, 'calendars');
        $calendars->setAccessible(true);
        $calendars->setValue(null, []);
    }

    /**
     * The calendar overview must render when a visible organizational city has child cities.
     */
    public function test_calendar_renders_for_visible_organization_with_child_city(): void
    {
        $organization = City::factory()->create(['is_org' => true]);
        $childCity = City::factory()->create(['parent_id' => $organization->id]);
        $otherOrganization = City::factory()->create(['is_org' => true]);
        $otherChildCity = City::factory()->create(['parent_id' => $otherOrganization->id]);
        Service::factory()->create([
            'city_id' => $childCity->id,
            'date' => now()->startOfMonth(),
        ]);
        $user = User::factory()->create();
        $user->cities()->attach([
            $organization->id => ['permission' => 'r'],
            $otherOrganization->id => ['permission' => 'r'],
        ]);

        $response = $this->actingAs($user)->get(route('calendar'));

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Calendar/Calendar')
            ->where('cities.0.childIds', [$childCity->id])
            ->where('cities.1.childIds', [$otherChildCity->id]));
    }
}
