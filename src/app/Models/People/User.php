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

namespace App\Models\People;

use App\Facades\Settings;
use App\HomeScreens\AbstractHomeScreen;
use App\Models\Calendar\External\CalendarConnection;
use App\Models\Comment;
use App\Models\Leave\Absence;
use App\Models\Leave\Pool;
use App\Models\Leave\Poolmaster;
use App\Models\Leave\Replacement;
use App\Models\Parish;
use App\Models\Places\City;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\UserSetting;
use App\Services\NameService;
use App\Services\RoleService;
use App\Services\SettingsService;
use App\Services\UserAccessService;
use App\Services\UserCalendarConnectionService;
use App\Services\UserCommentService;
use App\Services\UserCredentialRevocationService;
use App\Services\UserLeaveService;
use App\Services\UserMergeService;
use App\Services\UserParishService;
use App\Services\UserSubscriptionService;
use Database\Factories\People\UserFactory;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use RoundlyConsulting\TwoFactor\Concerns\HasTwoFactorAuthentication;
use RoundlyConsulting\TwoFactor\Contracts\TwoFactorAuthenticatable;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Traits\HasRoles;

/**
 * Class User
 *
 * @property int<0, max> $id
 * @property bool $canEdit Whether the viewing user may edit this user.
 * @property Collection<int, User> $duplicates Potential duplicate accounts.
 * @property string $fullNameText Display name for duplicate lists.
 * @property-read \Illuminate\Database\Eloquent\Collection<int, City&object{pivot: Pivot&object{permission: string}}> $cities Cities with this user's access level.
 */
class User extends Authenticatable implements PasskeyUser, TwoFactorAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, HasTwoFactorAuthentication, Notifiable, PasskeyAuthenticatable;

    public const NAME_FORMAT_DEFAULT = 1;

    public const NAME_FORMAT_INITIAL_AND_LAST = 2;

    public const NAME_FORMAT_FIRST_AND_LAST = 3;

    /** @var string */
    public $guard_name = 'web';

    /** @var array<int|string, bool> */
    private array $poolmasterCityCache = [];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'first_name',
        'last_name',
        'title',
        'email',
        'is_official_user',
        'password',
        'notifications',
        'office',
        'address',
        'phone',
        'preference_cities',
        'new_features',
        'manage_absences',
        'api_token',
        'own_website',
        'own_podcast_title',
        'own_podcast_url',
        'own_podcast_spotify',
        'own_podcast_itunes',
        'show_vacations_with_services',
        'needs_replacement',
        'image',
        'must_change_password',
    ];

    /**
     * Return the casts for persisted user attributes, including two-factor
     * secrets and recovery-code storage supplied by the package.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'new_features' => 'datetime',
            'is_official_user' => 'boolean',
            'is_locked' => 'boolean',
            'security_onboarding_email_logins' => 'integer',
            'security_onboarding_last_shown_at' => 'datetime',
            ...$this->twoFactorCasts(),
        ];
    }

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    // this is for laravel-permissions, to always use web guard when matching permissions
    protected $appends = [
        'isOfficialUser',
        'isAdmin',
        'isSuperAdmin',
        'isLocalAdmin',
        'isPastor',
        'sortName',
        'name',
    ];

    /**
     * @var string
     */
    protected $orderBy = 'last_name';

    /**
     * @var string
     */
    protected $orderDirection = 'ASC';

    /** @var string[] cached user settings */
    protected $settings = [];

    // ACCESSORS

    /** Return the user's formatted full name. */
    public function getNameAttribute(): string
    {
        return $this->nameService()->format(NameService::FIRST_LAST);
    }

    /**
     * @return City[]|\Illuminate\Database\Eloquent\Collection
     */
    public function getAdminCitiesAttribute()
    {
        if ($this->isSuperAdmin) {
            return City::all();
        }

        return $this->adminCities()->get();
    }

    /**
     * @return BelongsToMany<City, $this>
     */
    public function adminCities()
    {
        return $this->belongsToMany(City::class)->withPivot('permission')->wherePivotIn('permission', ['a']);
    }

    /**
     * @return list<string>
     */
    public function getAllPermissionsAttribute()
    {
        $permissions = [];
        $currentUser = Auth::user();
        foreach (Permission::all() as $permission) {
            if ($currentUser?->can($permission->name) === true) {
                $permissions[] = $permission->name;
            }
        }

        return $permissions;
    }

    /**
     * @return bool
     */
    public function getIsAdminAttribute()
    {
        return $this->hasRole(RoleService::ROLE_ADMIN) || $this->hasRole(RoleService::ROLE_SUPER_ADMIN);
    }

    /** Return whether the user has the global super-administrator role. */
    public function getIsSuperAdminAttribute(): bool
    {
        return $this->hasRole(RoleService::ROLE_SUPER_ADMIN);
    }

    /**
     * @return bool
     */
    public function getIsLocalAdminAttribute()
    {
        return (! $this->isAdmin) && (count($this->adminCities) > 0);
    }

    /** Return the persisted classification for an official user account. */
    public function getIsOfficialUserAttribute(): bool
    {
        return (bool) ($this->attributes['is_official_user'] ?? false);
    }

    /** Return whether an administrator has blocked this account's web access. */
    public function getIsLockedAttribute(): bool
    {
        return (bool) ($this->attributes['is_locked'] ?? false);
    }

    /**
     * @return bool
     */
    public function getIsPastorAttribute()
    {
        return $this->hasRole(RoleService::ROLE_PASTOR);
    }

    /** Return whether the user has the deacon role. */
    public function getIsDeaconAttribute(): bool
    {
        return $this->hasRole(RoleService::ROLE_DEACON);
    }

    /** Return whether the user is a pastor or deacon. */
    public function getIsPastorOrDeaconAttribute(): bool
    {
        return $this->isPastor || $this->isDeacon;
    }

    /**
     * @return string
     */
    public function getPlanNameAttribute()
    {
        return $this->lastName(true);
    }

    /**
     * @param  bool  $withTitle
     * @return string
     */
    public function lastName($withTitle = false)
    {
        return ($withTitle ? (is_string($this->title) && $this->title !== '' ? $this->title.' ' : '') : '').($this->last_name ?? '');
    }

    /** Return the family-name-first sorting label.
     * @return string
     */
    public function getSortNameAttribute()
    {
        return ($this->last_name ?? '').(is_string($this->first_name) && $this->first_name !== '' ? ', '.$this->first_name : '');
    }

    /**
     * @return City[]|\Illuminate\Database\Eloquent\Collection
     */
    public function getWritableCitiesAttribute()
    {
        return app(UserAccessService::class)->writableCities($this);
    }

    /**
     * @return BelongsToMany<City, $this>
     */
    public function writableCities()
    {
        return $this->belongsToMany(City::class)->withPivot('permission')->wherePivotIn('permission', ['w', 'a']);
    }

    /** Return replacements currently assigned to this user.
     * @return \Illuminate\Database\Eloquent\Collection<int, Replacement>
     */
    public function currentReplacements()
    {
        return app(UserLeaveService::class)->currentReplacements($this);
    }

    /** Return pools currently mastered by this user.
     * @return \Illuminate\Database\Eloquent\Collection<int, Poolmaster>
     */
    public function currentlyMasteredPools()
    {
        return app(UserLeaveService::class)->currentlyMasteredPools($this);
    }
    // END ACCESSORS

    // MUTATORS
    /**
     * Automatically hash password
     *
     * @param  string  $value  Plain-text password.
     * @return void
     */
    public function setPasswordAttribute($value)
    {
        if ($value === null || $value === '') {
            $this->attributes['password'] = $value;

            return;
        }

        // Laravel's authentication provider may assign an already rehashed
        // password hash to the model after a successful login. Do not hash
        // that hash a second time.
        $this->attributes['password'] = password_get_info((string) $value)['algoName'] !== 'unknown'
            ? $value
            : Hash::make($value);
    }
    // END MUTATORS

    // SCOPES
    /**
     * Query for users subscribed to a specific service
     *
     * This requires one of two condition sets to be true:
     * 1) User is subscribed to all services for this city
     * 2) User is subscribed to own services for this city AND is a participant in this service
     *
     * @param  bool  $isNew  True, if this is a newly created service
     * @param  Builder<static>  $query  Query being filtered.
     * @return mixed
     */
    public function scopeSubscribedTo(Builder $query, Service $service, $isNew = false)
    {
        return app(UserSubscriptionService::class)->applySubscribedToScope($query, $service, (bool) $isNew);
    }

    /**
     * @param  Builder<static>  $query  Query being filtered.
     * @return Builder<static>
     */
    public function scopeVisibleFor(Builder $query, User $user)
    {
        return $query->whereHas('cityScopes', function (Builder $q) use ($user) {
            $q->whereIn('city_id', $user->cities->pluck('id'));
        });
    }

    // END SCOPES
    // SETTERS
    /**
     * @param  int|string  $name  Identifier or name of the user.
     * @return int|string User identifier.
     */
    public static function createIfNotExists($name)
    {
        $resolvedId = $name;
        if ((! is_numeric($name)) || (User::find($name) === false)) {
            $title = $firstName = $lastName = '';
            if (strpos($name, '_') === false) {
                // split participant name into its parts
                $tmp = explode(' ', $name);
                if (count($tmp) == 3) {
                    $title = array_shift($tmp);
                }
                if (count($tmp) == 2) {
                    $firstName = array_shift($tmp);
                }
                $lastName = array_shift($tmp);
            } elseif ((substr($name, 0, 1) == '"') && (substr($name, -1, 1) == '"')) {
                // allow submitting participant names in double quotes ("participant name"), which will prevent splitting
                $name = substr($name, 1, -1);
            } else {
                // allow submitting participant name with an underscore, which will prevent splitting
                $name = str_replace('_', ' ', $name);
            }
            $user = new User(
                [
                    'office' => '',
                    'phone' => '',
                    'address' => '',
                    'preference_cities' => '',
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'title' => $title,
                ]
            );
            $user->save();
            $resolvedId = $user->id;
        }

        return $resolvedId;
    }

    /** Register the default ordering global scope. */
    protected static function boot()
    {
        parent::boot();

        static::addGlobalScope('order', function (Builder $builder) {
            $builder->orderBy('last_name', 'asc')->orderBy('first_name', 'asc');
        });
    }

    /**
     * @return mixed
     */
    public function absencesToBeApproved()
    {
        return app(UserLeaveService::class)->absencesToBeApproved($this);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    public function approvableUsers()
    {
        return app(UserLeaveService::class)->approvableUsers($this);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function approvers()
    {
        return $this->belongsToMany(User::class, 'user_approver', 'user_id', 'approver_id');
    }

    /**
     * @return HasMany<CalendarConnection, User>
     */
    public function calendarConnections()
    {
        return app(UserCalendarConnectionService::class)->relation($this);
    }

    /**
     * Check if the user has at least one of an array of permissions
     *
     * @param  string[]  $permissions
     * @param  mixed  $data
     * @return bool
     */
    public function canAny($permissions, $data = null)
    {
        $can = false;
        foreach ($permissions as $permission) {
            $can = $can || $this->can($permission, $data);
        }

        return $can;
    }

    /**
     * @return BelongsToMany<City, $this>
     */
    public function cityScopes()
    {
        return $this->belongsToMany(City::class, 'user_scopes');
    }

    /**
     * @return HasMany<Comment, User>
     */
    public function comments()
    {
        return app(UserCommentService::class)->relation($this);
    }

    /**
     * Ensure certain user settings are present, if not, set a sensible default
     *
     * @return void
     */
    public function ensureDefaultSettings()
    {
        $needReload = false;
        $settings = Settings::all($this);
        /** @var array<string, mixed> $defaults */
        $defaults = config('user-settings.defaults');
        foreach ($defaults as $key => $defaultSetting) {
            if (! isset($settings[$key])) {
                $settings[$key] = $defaultSetting;
                Settings::set($this, $key, $defaultSetting);
            } else {
                if (is_array($defaultSetting)) {
                    if (is_array($settings[$key])) {
                        $settings[$key] = array_replace_recursive($defaultSetting, $settings[$key]);
                    } else {
                        $settings[$key] = $defaultSetting;
                    }
                    Settings::set($this, $key, $settings[$key]);
                }
            }
        }
    }

    /**
     * @param  string  $key  Setting key.
     * @return void
     *
     * @throws Exception
     */
    public function forgetSetting($key)
    {
        if ($this->hasSetting($key)) {
            /** @var UserSetting $setting */
            $setting = $this->getSetting($key, null, true);
            $setting->delete();
        }
    }

    /**
     * @param  string  $key  Setting key.
     * @return bool
     */
    public function hasSetting($key)
    {
        return Settings::has($this, $key);
    }

    /**
     * @param  null  $default
     * @param  bool  $returnObject
     * @param  bool  $unserialize
     * @return UserSetting|mixed
     */
    /**
     * Read a user setting with an arbitrary fallback value.
     *
     * @param  string  $key  Setting key.
     * @param  mixed  $default  Value returned when the setting is absent.
     * @param  bool  $returnObject  Whether the setting model is returned.
     * @return mixed
     */
    public function getSetting($key, $default = null, $returnObject = false)
    {
        /** @var null $default */
        $settingDefault = $default;

        return Settings::get($this, $key, $settingDefault, $returnObject);
    }

    /**
     * Get the user's name in one of the predefined formats
     *
     * @param  int  $format
     * @param  bool  $withTitle
     * @return string
     */
    public function formattedName($format = self::NAME_FORMAT_DEFAULT, $withTitle = true)
    {
        switch ($format) {
            case self::NAME_FORMAT_INITIAL_AND_LAST:
                return $this->initialedName($withTitle);
            case self::NAME_FORMAT_FIRST_AND_LAST:
                return $this->fullName($withTitle);
        }

        return $this->lastName($withTitle);
    }

    /**
     * @param  bool  $withTitle
     * @return string
     */
    public function initialedName($withTitle = false)
    {
        return ($withTitle ? (is_string($this->title) && $this->title !== '' ? $this->title.' ' : '') : '')
            .(is_string($this->first_name) && $this->first_name !== '' ? substr($this->first_name, 0, 1).'app ' : '')
            .($this->last_name ?? '');
    }

    /**
     * @param  bool  $withTitle
     * @return string
     */
    public function fullName($withTitle = false)
    {
        return $this->nameService()->format(
            $withTitle ? NameService::TITLE_FIRST_LAST : NameService::FIRST_LAST
        );
    }

    /**
     * Get an instance of the HomeScreen for this user
     *
     * @return AbstractHomeScreen|null
     */
    public function getHomeScreen()
    {
        /** @var string $homeScreen */
        $homeScreen = $this->getSetting('homeScreen', 'route:calendar');
        if (substr($homeScreen, 0, 11) == 'homescreen:') {
            $homeScreenClass = 'App\\HomeScreens\\'.ucfirst(substr($homeScreen, 11)).'HomeScreen';
            if (class_exists($homeScreenClass) && is_subclass_of($homeScreenClass, AbstractHomeScreen::class)) {
                return new $homeScreenClass;
            }
        }

        return null;
    }

    /** Return the model field used for its profile image.
     * @return string
     */
    public function getImageField()
    {
        return 'image';
    }

    /**
     * @return mixed
     */
    public function getSortedCities()
    {
        if ($this->hasSetting('sorted_cities')) {
            /** @var string $sortedCities */
            $sortedCities = $this->getSetting('sorted_cities');
            $ids = explode(',', $sortedCities);

            return City::whereIn('id', $ids)->get()->sortBy(
                function (City $model) use ($ids) {
                    $key = $model->getKey();

                    return array_search(is_scalar($key) ? (string) $key : '', $ids, true);
                }
            );
        } else {
            // default if user preference not set:
            $cities = $this->visibleCities;
            /** @var array<int, string> $cityIds */
            $cityIds = $cities->pluck('id')->toArray();
            $this->setSetting('sorted_cities', implode(',', $cityIds));

            return $cities;
        }
    }

    /** Persist one user setting.
     * @param  string  $key  Setting key.
     * @param  mixed  $value  Value to store.
     * @return mixed
     */
    public function setSetting($key, $value)
    {
        return Settings::set($this, $key, $value);
    }

    /**
     * Get the users subscription type for a city
     *
     * @param  int|City  $city  City or its identifier.
     * @return int
     */
    public function getSubscriptionType($city)
    {
        return app(UserSubscriptionService::class)->typeFor($this, $city);
    }

    /**
     * Get a single subscription for a specific city
     *
     * If no subscription is present yet, it will be created with type SUBSCRIBE_NONE
     *
     * @param  int|City  $city
     * @return Subscription
     */
    public function getSubscription($city)
    {
        return app(UserSubscriptionService::class)->for($this, $city);
    }

    /**
     * @return HasMany<Subscription, User>
     */
    public function subscriptions()
    {
        return app(UserSubscriptionService::class)->relation($this);
    }

    /**
     * @return mixed
     */
    public function getToken()
    {
        return $this->api_token;
    }

    /**
     * Find all users for which this user may see the absences
     *
     * Permission logic:
     * (A) Pastors (role Pastor:in, Diakon:in) may see all fellow pastors in their district (cities with view rights), all staff in their home cities, and pastors sharing a pool
     * (B) Staff (users with manage_absences flag set) may see all fellow staff in their home city
     * (C) Users with pfarrer_urlaub_lesen may see pastors from explicitly assigned visibility pools
     * (D) Users without the manage_absences flag see nothing at all
     *
     * @return Collection<int, User>
     */
    public function getViewableAbsenceUsers()
    {
        return app(UserLeaveService::class)->viewableAbsenceUsers($this);
    }

    /**
     * @return BelongsToMany<City, $this>
     */
    public function homeCities()
    {
        return $this->belongsToMany(City::class, 'user_home');
    }

    /**
     * @param  bool  $returnAbsence
     * @param  mixed  $date  Date to check.
     * @return bool|Absence|null
     *
     * @throws Exception
     */
    public function isAbsent($date, $returnAbsence = false)
    {
        return app(UserLeaveService::class)->isAbsent($this, $date, (bool) $returnAbsence);
    }

    /**
     * @param  bool  $returnServices
     * @param  mixed  $date  Date to check.
     * @return \Illuminate\Database\Eloquent\Collection<int, Service>|bool|null
     */
    public function isBusy($date, $returnServices = false)
    {
        return app(UserLeaveService::class)->isBusy($this, $date, (bool) $returnServices);
    }

    /**
     * @param  bool  $returnAbsence
     * @param  mixed  $date  Date to check.
     * @return Absence|bool|null
     *
     * @throws Exception
     */
    public function isReplacement($date, $returnAbsence = false)
    {
        return app(UserLeaveService::class)->isReplacement($this, $date, (bool) $returnAbsence);
    }

    /** Merge this user into another account and transfer its associations.
     * @return void
     */
    public function mergeInto(User $user)
    {
        app(UserMergeService::class)->merge($this, $user);
    }

    /**
     * Cities to which the user has at least read access.
     *
     * @return BelongsToMany<City, $this>
     */
    public function cities()
    {
        return $this->belongsToMany(City::class)
            ->withPivot('permission');
    }

    /**
     * @return BelongsToMany<Parish, User>
     */
    public function parishes()
    {
        return app(UserParishService::class)->relation($this);
    }

    /**
     * @param  City|int|string  $city  City or its identifier.
     * @return string|null
     */
    public function permissionForCity($city)
    {
        return app(UserAccessService::class)->permissionForCity($this, $city);
    }

    /**
     * @return BelongsToMany<Pool, User>
     */
    public function pools()
    {
        return app(UserLeaveService::class)->poolsRelation($this);
    }

    /** Return pools whose pastors this user may see in the absence planner.
     * @return BelongsToMany<Pool, User>
     */
    public function visiblePools()
    {
        return app(UserLeaveService::class)->visiblePoolsRelation($this);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function relatedUsers()
    {
        return $this->belongsToMany(User::class, 'user_user', 'user_id', 'related_user_id')->withPivot('relation');
    }

    /**
     * @return BelongsToMany<Service, $this>
     */
    public function services()
    {
        return $this->belongsToMany(Service::class)
            ->withTimestamps()
            ->withPivot('category');
    }

    /** Replace city subscriptions from a city/type map.
     * @param  array<int|string, mixed>  $subscriptions  Subscription settings.
     * @return void
     */
    public function setSubscriptionsFromArray($subscriptions)
    {
        app(UserSubscriptionService::class)->setMany($this, $subscriptions);
    }

    /**
     * Set the user's subscription for a city
     *
     * @param  City|int  $city  City
     * @param  int  $type  Subscription type
     * @return Subscription
     */
    public function setSubscription($city, int $type)
    {
        return app(UserSubscriptionService::class)->set($this, $city, $type);
    }

    /**
     * Sync related users list for a specific kind of relation
     *
     * @param  string  $relation  Relation name.  Kind of relation
     * @param  string  $relationString  Pivot value.  Relation pivot string
     * @param  array<int, int>  $userIds  User identifiers.  User ids
     * @return void
     */
    public function syncRelatedUsers($relation, $relationString, $userIds)
    {
        /** @var BelongsToMany<User, $this> $relationship */
        $relationship = $this->$relation();
        $relationship->sync([]);
        foreach ($userIds as $userId) {
            $relationship->attach([$userId => ['relation' => $relationString]]);
        }
    }

    /** Return teams assigned to the user.
     * @return BelongsToMany<Team, $this>
     */
    public function teams()
    {
        return $this->belongsToMany(Team::class);
    }

    /**
     * Update this users permissions from an array
     * Format [ city_id => ['permission' => level]]
     *
     * @param  array<int|string, mixed>  $permissions  Permissions by city.
     * @return void
     */
    public function updateCityPermissions($permissions, ?User $actingUser = null)
    {
        app(UserAccessService::class)->updateCityPermissions($this, $permissions, $actingUser);
    }

    /**
     * Widerruft alle persönlichen, OAuth- und Download-Zugangsdaten dieses Kontos.
     */
    public function revokeAccountCredentials(
        bool $deactivatePersonalClients = true,
        bool $clearLegacyToken = true,
    ): void {
        app(UserCredentialRevocationService::class)->revokeAllForUser(
            $this,
            $deactivatePersonalClients,
            $clearLegacyToken,
        );
    }

    /**
     * Widerruft bei einer Kontosperre GraphQL-, OAuth- und Download-Zugangsdaten und erhält DAV-Tokens.
     */
    public function revokeCredentialsForLock(): void
    {
        app(UserCredentialRevocationService::class)->revokeForLock($this);
    }

    /**
     * Check if another user has admin rights for this user
     * This is the case, if the other user administers one of this users homeCities
     *
     * @param  User  $user  Potential administrator.  User User to be checked for admin rights
     * @return bool
     */
    public function administeredBy($user)
    {
        return app(UserAccessService::class)->administeredBy($this, $user);
    }

    /**
     * @return HasMany<UserSetting, User>
     */
    public function userSettings()
    {
        return app(SettingsService::class)->relation($this);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function vacationAdmins()
    {
        return $this->belongsToMany(User::class, 'user_user', 'user_id', 'related_user_id')->wherePivot(
            'relation',
            '=',
            'vacation_admin'
        );
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function vacationApprovers()
    {
        return $this->belongsToMany(User::class, 'user_user', 'user_id', 'related_user_id')->wherePivot(
            'relation',
            'vacation_approver'
        );
    }

    /**
     * @return BelongsToMany<City, $this>
     */
    public function visibleCities()
    {
        return $this->cities();
    }

    /**
     * @return BelongsToMany<City, $this>
     */
    public function writableCitiesWithoutAdmin()
    {
        return $this->belongsToMany(City::class)->withPivot('permission')->wherePivotIn('permission', ['w']);
    }

    /** Build the user's name-formatting service. */
    public function nameService(): NameService
    {
        return NameService::fromUser($this);
    }

    /**
     * @param  int  $format  Name format constant.
     * @return ($format is NameService::LAST_FIRST_ARRAY ? list<string> : string)
     */
    public function formatName($format)
    {
        return $this->nameService()->format($format);
    }

    /**
     * Determine whether the user is an active poolmaster for a city today.
     *
     * @return bool
     */
    public function isCurrentlyPoolmasterForCity(City $city)
    {
        $cacheKey = (string) $city->id;
        if (array_key_exists($cacheKey, $this->poolmasterCityCache)) {
            return $this->poolmasterCityCache[$cacheKey];
        }
        $this->poolmasterCityCache[$cacheKey] = app(UserLeaveService::class)->isCurrentlyPoolmasterForCity($this, $city);

        return $this->poolmasterCityCache[$cacheKey];
    }
}
