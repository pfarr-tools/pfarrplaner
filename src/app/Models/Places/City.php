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

namespace App\Models\Places;

use App\Models\AbstractModel;
use App\Models\Ads\AdChannel;
use App\Models\Leave\Pool;
use App\Models\Location;
use App\Models\Parish;
use App\Models\People\User;
use App\Models\Service;
use App\Services\RoleService;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Collection;

/**
 * Class City
 *
 * @property bool $hasGoogleToken Ob ein Google-Zugriffstoken hinterlegt ist, ohne dessen Wert preiszugeben.
 * @property bool $hasKonfiAppKey Ob ein KonfiApp-Schlüssel hinterlegt ist, ohne dessen Wert preiszugeben.
 * @property bool $hasCommuniAppToken Ob ein CommuniApp-Token hinterlegt ist, ohne dessen Wert preiszugeben.
 * @property-read Pivot&object{permission: string, connection_type: int|null} $pivot Pivot data when loaded through a many-to-many relation.
 */
class City extends AbstractModel
{
    protected static string $prefix = 'kirchengemeinde';

    protected static string $prefixPlural = 'kirchengemeinden';

    public static array $exceptRoutes = ['web' => ['show'], 'api' => ['show']];

    public static array $validationRules = [
        'name' => 'required|max:255',
        'public_events_calendar_url' => 'nullable',
        'default_offering_goal' => 'nullable',
        'default_offering_description' => 'nullable',
        'default_funeral_offering_goal' => 'nullable',
        'default_funeral_offering_description' => 'nullable',
        'default_wedding_offering_goal' => 'nullable',
        'default_wedding_offering_description' => 'nullable',
        'op_domain' => 'nullable',
        'op_customer_key' => 'nullable',
        'op_customer_token' => 'nullable',
        'podcast_title' => 'nullable|string',
        'podcast_logo' => 'nullable|string',
        'sermon_default_image' => 'nullable|string',
        'homepage' => 'nullable|string',
        'podcast_owner_name' => 'nullable|string',
        'podcast_owner_email' => 'nullable|string',
        'google_auth_code' => 'nullable|string',
        'google_access_token' => 'nullable|string',
        'google_refresh_token' => 'nullable|string',
        'youtube_channel_url' => 'nullable|string',
        'konfiapp_apikey' => 'nullable|string',
        'youtube_active_stream_id' => 'nullable|string',
        'youtube_passive_stream_id' => 'nullable|string',
        'youtube_auto_startstop' => 'nullable|int',
        'youtube_cutoff_days' => 'nullable|int',
        'default_offering_url' => 'nullable|string',
        'offering_certificate_email' => 'nullable|email',
        'electronic_offering_signatures' => 'nullable|boolean',
        'youtube_self_declared_for_children' => 'nullable|int',
        'communiapp_url' => 'nullable|string',
        'communiapp_token' => 'nullable|string',
        'communiapp_default_group_id' => 'nullable|int',
        'communiapp_use_outlook' => 'nullable|int',
        'communiapp_use_op' => 'nullable|int',
        'konfiapp_default_type' => 'nullable|string',
        'official_name' => 'nullable|string',
        'default_ministries' => 'nullable',
        'iban' => 'nullable|string',
        'bic' => 'nullable|string',
        'is_org' => 'nullable|bool',
        'parent_id' => 'nullable|int|exists:cities,id',
        'childIds' => 'nullable|array',
        'childIds.*' => 'nullable|int|exists:cities,id',
    ];

    public static $adminIcon = 'mdi mdi-church';

    /** @var array<string, string> Casts for city-level feature switches. */
    protected $casts = [
        'electronic_offering_signatures' => 'boolean',
        'is_org' => 'boolean',
        'youtube_auto_startstop' => 'boolean',
    ];

    public static $adminGroup = 'Orte';

    /**
     * Integrationsgeheimnisse, die serverseitig bleiben und niemals in JSON-,
     * Inertia- oder Resource-Ausgaben serialisiert werden dürfen.
     *
     * @var list<string>
     */
    protected $hidden = [
        'google_auth_code',
        'google_access_token',
        'google_refresh_token',
        'communiapp_token',
        'konfiapp_apikey',
        'op_customer_key',
        'op_customer_token',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'public_events_calendar_url',
        'default_offering_goal',
        'default_offering_description',
        'default_funeral_offering_goal',
        'default_funeral_offering_description',
        'default_wedding_offering_goal',
        'default_wedding_offering_description',
        'op_domain',
        'op_customer_key',
        'op_customer_token',
        'podcast_title',
        'podcast_logo',
        'sermon_default_image',
        'homepage',
        'podcast_owner_name',
        'podcast_owner_email',
        'google_auth_code',
        'google_access_token',
        'google_refresh_token',
        'youtube_channel_url',
        'konfiapp_apikey',
        'youtube_active_stream_id',
        'youtube_passive_stream_id',
        'youtube_auto_startstop',
        'youtube_cutoff_days',
        'default_offering_url',
        'offering_certificate_email',
        'electronic_offering_signatures',
        'youtube_self_declared_for_children',
        'communiapp_url',
        'communiapp_token',
        'communiapp_default_group_id',
        'communiapp_use_outlook',
        'communiapp_use_op',
        'konfiapp_default_type',
        'official_name',
        'logo',
        'default_ministries',
        'iban',
        'bic',
        'parent_id',
        'is_org',
    ];

    /**
     * Öffentlich unbedenkliche Zusatzfelder, die den Konfigurationszustand
     * ohne Preisgabe der zugehörigen Geheimnisse abbilden.
     *
     * `label` stammt aus AbstractModel und muss hier mitgeführt werden, weil
     * eine Deklaration in der Unterklasse die Elterndeklaration ersetzt.
     *
     * @var list<string>
     */
    protected $appends = ['label', 'hasGoogleToken', 'hasKonfiAppKey', 'hasCommuniAppToken'];

    /**
     * @var string
     */
    protected $orderBy = 'name';

    /**
     * @var string
     */
    protected $orderDirection = 'ASC';

    /**
     * @return HasMany<Location, $this>
     */
    public function locations()
    {
        return $this->hasMany(Location::class);
    }

    /**
     * @return BelongsToMany<Pool, $this>
     */
    public function pools()
    {
        return $this->belongsToMany(Pool::class);
    }

    /**
     * @return HasManyThrough<Service, Location, $this>
     */
    public function services()
    {
        return $this->hasManyThrough(Service::class, Location::class);
    }

    /**
     * @return HasMany<Parish, $this>
     */
    public function parishes()
    {
        return $this->hasMany(Parish::class);
    }

    /**
     * Return pastors assigned to this city as home city.
     *
     * @return BelongsToMany<User, $this>
     */
    public function pastors()
    {
        return $this->belongsToMany(User::class, 'user_home')->role('Pfarrer:in');
    }

    /**
     * @return HasMany<AdChannel, $this>
     */
    public function adChannels()
    {
        return $this->hasMany(AdChannel::class);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * Check if this city is administered by a particular use
     *
     * @param  User  $user  User
     * @return bool True if user has admin rights here
     */
    public function administeredBy(User $user)
    {
        if ($user->hasRole(RoleService::ROLE_SUPER_ADMIN)) {
            return true;
        }
        $city = $user->cities->where('id', $this->id)->first();
        if ($city !== null && ($city->pivot->permission == 'a')) {
            return true;
        }

        return false;
    }

    /**
     * Get the default ad channels for this city
     *
     * @return Collection<array-key, mixed>
     */
    public function getDefaultAdChannels()
    {
        /** @var array<array-key, mixed> $channels */
        $channels = [];
        /** @var array<array-key, array<string, mixed>> $channelsConfig */
        $channelsConfig = config('ads.channels');
        foreach ($channelsConfig as $key => $channelConfig) {
            /** @var string $dependsOn */
            $dependsOn = $channelConfig['depends_on'] ?? '';
            if ($dependsOn !== '') {
                /*
                    some adChannels have a dependency on a specific property of the City model
                    e.g. a CommuniApp AdChannel will only be shown if the city has a communiapp_token
                */
                if ((bool) $this->{$dependsOn}) {
                    $channels[$key] = $channelConfig;
                }
            } else {
                $channels[$key] = $channelConfig;
            }
        }

        return collect($channels);
    }

    /**
     * Return configured and stored advertising channels for this city.
     *
     * @return Collection<array-key, mixed> Active advertising channels sorted by name.
     */
    public function getActiveAdChannels()
    {
        return $this->getDefaultAdChannels()
            ->merge($this->adChannels->keyBy('slug'))
            ->sortBy('name');

    }

    /**
     * @return BelongsToMany<User, $this, Pivot>
     */
    public function scopedUsers()
    {
        return $this->belongsToMany(User::class, 'user_scopes');
    }

    /**
     * Check if this city has any locations where seating is defined
     *
     * @return bool True if such locations exist
     */
    public function hasRegistrableLocations()
    {
        return Location::where('city_id', $this->id)->whereHas('seatingSections')->count() > 0;
    }

    /**
     * Zeigt an, ob für die Gemeinde ein Google-Zugriffstoken hinterlegt ist.
     *
     * Der Wert wird aus dem Rohattribut abgeleitet, damit das durch `$hidden`
     * geschützte Token nicht über Serialisierung oder Accessor-Ketten
     * zurückfließt.
     *
     * @return bool Wahr, wenn ein nicht leerer Wert gespeichert ist.
     */
    public function getHasGoogleTokenAttribute(): bool
    {
        return filled($this->getRawOriginal('google_access_token'));
    }

    /**
     * Zeigt an, ob für die Gemeinde ein KonfiApp-API-Schlüssel hinterlegt ist.
     *
     * @return bool Wahr, wenn ein nicht leerer Wert gespeichert ist.
     */
    public function getHasKonfiAppKeyAttribute(): bool
    {
        return filled($this->getRawOriginal('konfiapp_apikey'));
    }

    /**
     * Zeigt an, ob für die Gemeinde ein CommuniApp-Token hinterlegt ist.
     *
     * @return bool Wahr, wenn ein nicht leerer Wert gespeichert ist.
     */
    public function getHasCommuniAppTokenAttribute(): bool
    {
        return filled($this->getRawOriginal('communiapp_token'));
    }

    /**
     * Zerlege die im Modell gespeicherte Trennliste in einzelne Dienste.
     *
     * Ein fehlender Datenbankwert wird als leere Liste behandelt, damit neu
     * angelegte Gemeinden ohne gesetzte Standarddienste serialisierbar bleiben.
     *
     * @return list<string> Standarddienste der Gemeinde.
     */
    public function getDefaultMinistriesAttribute()
    {
        /** @var string $defaultMinistries */
        $defaultMinistries = $this->attributes['default_ministries'] ?? '';

        return explode('||', $defaultMinistries);
    }

    /**
     * @param  string[]  $ministries
     */
    public function setDefaultMinistriesAttribute(array $ministries): void
    {
        $this->attributes['default_ministries'] = implode('||', $ministries);
    }

    /**
     * Return default values for a newly initialized city.
     *
     * @return array<string, mixed> Default city attributes.
     */
    public function fillDefaults(): array
    {
        return ['default_ministries' => []];
    }

    /**
     * Updates the children relationship for the current model based on the provided input.
     *
     * @param  array<string, mixed>  $input  An associative array containing child IDs in the 'childIds' key.
     * @return void
     */
    public function setChildrenFromInput(array $input)
    {
        $this->children()->update(['parent_id' => null]);
        /** @var array<int, int> $childIds */
        $childIds = $input['childIds'] ?? [];
        if (count($childIds) !== 0) {
            City::whereIn('id', $childIds)->update(['parent_id' => $this->id]);
        }

    }
}
