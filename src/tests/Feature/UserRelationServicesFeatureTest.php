<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <christoph@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace Tests\Feature;

use App\Models\People\User;
use App\Services\SettingsService;
use App\Services\UserCalendarConnectionService;
use App\Services\UserCommentService;
use App\Services\UserLeaveService;
use App\Services\UserParishService;
use App\Services\UserSubscriptionService;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prüft die Kompatibilitätsbeziehungen der ausgelagerten Benutzerdienste.
 */
class UserRelationServicesFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Prüft, dass alle Beziehungen weiterhin über das Modell und die Dienste verfügbar sind.
     */
    public function test_relation_services_return_the_same_relationship_types(): void
    {
        $user = User::factory()->create();

        self::assertInstanceOf(HasMany::class, app(UserCalendarConnectionService::class)->relation($user));
        self::assertInstanceOf(HasMany::class, $user->calendarConnections());
        self::assertInstanceOf(HasMany::class, app(UserCommentService::class)->relation($user));
        self::assertInstanceOf(HasMany::class, $user->comments());
        self::assertInstanceOf(BelongsToMany::class, app(UserParishService::class)->relation($user));
        self::assertInstanceOf(BelongsToMany::class, $user->parishes());
        self::assertInstanceOf(HasMany::class, app(UserSubscriptionService::class)->relation($user));
        self::assertInstanceOf(HasMany::class, $user->subscriptions());
        self::assertInstanceOf(BelongsToMany::class, app(UserLeaveService::class)->poolsRelation($user));
        self::assertInstanceOf(BelongsToMany::class, $user->pools());
        self::assertInstanceOf(BelongsToMany::class, $user->visiblePools());
        self::assertInstanceOf(HasMany::class, app(SettingsService::class)->relation($user));
        self::assertInstanceOf(HasMany::class, $user->userSettings());
    }
}
