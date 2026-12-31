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
use App\Models\Subscription;
use App\Services\UserSubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prüft die extrahierten Benachrichtigungsabonnements eines Benutzers.
 */
class UserSubscriptionServiceFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_defaults_updates_bulk_and_delegation(): void
    {
        $user = User::factory()->createOne();
        $cityA = City::factory()->createOne();
        $cityB = City::factory()->createOne();
        $service = app(UserSubscriptionService::class);

        $default = $service->for($user, $cityA);
        self::assertSame(Subscription::SUBSCRIBE_OWN, $default->subscription_type);
        self::assertSame(Subscription::SUBSCRIBE_OWN, $user->getSubscriptionType($cityA));

        $service->set($user, $cityA, Subscription::SUBSCRIBE_ALL);
        self::assertSame(Subscription::SUBSCRIBE_ALL, $user->getSubscriptionType($cityA));
        self::assertSame(1, $user->subscriptions()->where('city_id', $cityA->id)->count());

        $user->setSubscriptionsFromArray([$cityB->id => Subscription::SUBSCRIBE_TIME_CHANGES]);
        self::assertSame(Subscription::SUBSCRIBE_TIME_CHANGES, $service->typeFor($user, $cityB));
        self::assertSame(2, Subscription::query()->where('user_id', $user->id)->count());

        $user->setSubscription($cityB->id, Subscription::SUBSCRIBE_NONE);
        self::assertSame(Subscription::SUBSCRIBE_NONE, $user->getSubscriptionType($cityB));
    }
}
