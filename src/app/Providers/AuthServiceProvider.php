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
 *
 *
 * Pfarrplaner is based on the Laravel framework (https://laravel.com).
 * This file may contain code created by Laravel's scaffolding functions.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace App\Providers;

use App\Http\Middleware\RotateLegacyApiToken;
use App\Http\Middleware\Support\LegacyApiTokenRotation;
use App\Http\Middleware\ThrottleSensitiveEndpoints;
use App\Models\Ads\AdConfig;
use App\Models\Attachment;
use App\Models\Calendar\CalendarDefinition;
use App\Models\Calendar\External\CalendarConnection;
use App\Models\Comment;
use App\Models\DocumentArtifact;
use App\Models\DomainHistoryEntry;
use App\Models\Leave\Absence;
use App\Models\Leave\Replacement;
use App\Models\Liturgy\Psalm;
use App\Models\Liturgy\Song;
use App\Models\Liturgy\Songbook;
use App\Models\Location;
use App\Models\OfferingSettlement;
use App\Models\Parish;
use App\Models\People\Team;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Places\StreetRange;
use App\Models\Rites\Baptism;
use App\Models\Rites\Funeral;
use App\Models\Rites\Wedding;
use App\Models\Seating\Booking;
use App\Models\Sermon;
use App\Models\ServiceGroup;
use App\Models\Tag;
use App\Policies\AbsencePolicy;
use App\Policies\AdConfigPolicy;
use App\Policies\AttachmentPolicy;
use App\Policies\BaptismPolicy;
use App\Policies\BookingPolicy;
use App\Policies\CalendarConnectionPolicy;
use App\Policies\CalendarDefinitionPolicy;
use App\Policies\CityPolicy;
use App\Policies\CommentPolicy;
use App\Policies\DocumentArtifactPolicy;
use App\Policies\DomainHistoryPolicy;
use App\Policies\FuneralPolicy;
use App\Policies\LocationPolicy;
use App\Policies\OfferingSettlementPolicy;
use App\Policies\ParishPolicy;
use App\Policies\PsalmPolicy;
use App\Policies\ReplacementPolicy;
use App\Policies\SermonPolicy;
use App\Policies\ServiceGroupPolicy;
use App\Policies\ServicePolicy;
use App\Policies\SongbookPolicy;
use App\Policies\SongPolicy;
use App\Policies\StreetRangePolicy;
use App\Policies\TagPolicy;
use App\Policies\TeamPolicy;
use App\Policies\UserPolicy;
use App\Policies\WeddingPolicy;
use App\Services\ApiTokenAuthenticator;
use App\Services\RoleService;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Class AuthServiceProvider
 */
class AuthServiceProvider extends ServiceProvider
{
    public const SUPER = RoleService::ROLE_SUPER_ADMIN;

    public const ADMIN = RoleService::ROLE_ADMIN;

    /** @var list<string> Fähigkeiten mit eigenem Zielkonto-Schutz, die der Super-Admin-Hook nicht übersteuert. */
    private const SUBJECT_SPECIFIC_ABILITIES = [
        'manageAccount',
        'recoverTwoFactor',
        'viewRecoveryHistory',
    ];

    /**
     * The policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        User::class => UserPolicy::class,
        Booking::class => BookingPolicy::class,
        CalendarConnection::class => CalendarConnectionPolicy::class,
        CalendarDefinition::class => CalendarDefinitionPolicy::class,
        Location::class => LocationPolicy::class,
        City::class => CityPolicy::class,
        // Service::class => ServicePolicy::class,
        '\App\Models\Service' => ServicePolicy::class,
        'App\Models\Service' => ServicePolicy::class,
        Absence::class => AbsencePolicy::class,
        Replacement::class => ReplacementPolicy::class,
        AdConfig::class => AdConfigPolicy::class,
        Attachment::class => AttachmentPolicy::class,
        DocumentArtifact::class => DocumentArtifactPolicy::class,
        DomainHistoryEntry::class => DomainHistoryPolicy::class,
        OfferingSettlement::class => OfferingSettlementPolicy::class,
        Baptism::class => BaptismPolicy::class,
        Comment::class => CommentPolicy::class,
        Funeral::class => FuneralPolicy::class,
        Parish::class => ParishPolicy::class,
        Psalm::class => PsalmPolicy::class,
        Sermon::class => SermonPolicy::class,
        Song::class => SongPolicy::class,
        Songbook::class => SongbookPolicy::class,
        ServiceGroup::class => ServiceGroupPolicy::class,
        StreetRange::class => StreetRangePolicy::class,
        Tag::class => TagPolicy::class,
        Team::class => TeamPolicy::class,
        Wedding::class => WeddingPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();
        $this->registerAdditionalApiMiddleware();

        // Legacy-Tokens werden ausschließlich über den Authorization-Header
        // akzeptiert. Ein Query-Parameter landet in Server-, Proxy- und
        // Browserlogs und wird deshalb bewusst nicht mehr ausgelesen.
        Auth::viaRequest('legacy-api-token', function (Request $request) {
            $token = $request->bearerToken();
            if (! is_string($token) || $token === '') {
                return null;
            }

            $legacyUser = User::query()
                ->where('api_token', $token)
                ->orWhere('api_token', hash('sha256', $token))
                ->first();

            if (! $legacyUser instanceof User) {
                return ApiTokenAuthenticator::findUser($token);
            }

            if (LegacyApiTokenRotation::isRevoked($legacyUser)) {
                return null;
            }

            $request->attributes->set(
                LegacyApiTokenRotation::LEGACY_USER_ATTRIBUTE,
                $legacyUser->getKey()
            );

            return $legacyUser;
        });

        // Super-Administrator:in can do everything except subject-specific account management.
        Gate::before(
            function (mixed $user, string $ability) {
                if ($user instanceof User
                    && $user->hasRole(RoleService::ROLE_SUPER_ADMIN)
                    && ! in_array($ability, self::SUBJECT_SPECIFIC_ABILITIES, true)) {
                    return true;
                }
            }
        );

        Gate::define('calendar.month', 'App\Policies\CalendarPolicy@month');
        Gate::define('calendar.print', 'App\Policies\CalendarPolicy@print');
        Gate::define('calendar.printsetup', 'App\Policies\CalendarPolicy@printsetup');
    }

    /**
     * Hängt Ratenbegrenzung und Legacy-Token-Rotation an Web- und API-Gruppe.
     *
     * Die Registrierung erfolgt vor dem Laden der Routen, damit auch die
     * automatisch registrierten Modell-API-Routen die Middleware erhalten.
     * Bereits vorhandene, engere Limits einzelner Anmelde- und Passkey-Routen
     * bleiben davon unberührt.
     */
    private function registerAdditionalApiMiddleware(): void
    {
        /** @var Router $router */
        $router = $this->app->make('router');
        // Das allgemeine Limit muss vor den Weiterleitungen des Security-
        // Onboardings und der 2FA-Wiederherstellung greifen, sonst erreichen
        // Anfragen die Zählung gar nicht erst.
        $router->prependMiddlewareToGroup('web', ThrottleSensitiveEndpoints::class);
        $router->pushMiddlewareToGroup('api', RotateLegacyApiToken::class);
        $router->prependMiddlewareToGroup('api', ThrottleSensitiveEndpoints::class);
    }
}
