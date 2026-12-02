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

namespace App\Models\Rites;

use App\Calendars\AbstractCalendarItem;
use App\Calendars\SyncEngines\AbstractSyncEngine;
use App\Casts\EncryptedAttribute;
use App\DAV\DAVCalendarItem;
use App\DAV\HasDAVCalendarItems;
use App\Models\AbstractModel;
use App\Models\People\User;
use App\Models\Service;
use App\Traits\HasAttachmentsTrait;
use App\Traits\HasCommentsTrait;
use App\Traits\TracksDeletedByTrait;
use Carbon\Carbon;
use Database\Factories\Rites\FuneralFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;

/**
 * Class Funeral
 *
 * @property-read string|null $birthName Birth name recorded for the deceased.
 * @property int|string $age Age in years, or an empty string when unknown.
 */
class Funeral extends AbstractModel implements HasDAVCalendarItems
{
    /** @use HasFactory<FuneralFactory> */
    use HasAttachmentsTrait, HasCommentsTrait, HasFactory, SoftDeletes, TracksDeletedByTrait;

    protected static string $prefix = 'funeral';

    protected static string $prefixPlural = 'funerals';

    protected static string $path = '';

    public static array $exceptRoutes = [
        'web' => ['index', 'show', 'store', 'create', 'edit', 'update', 'destroy'],
        'api' => ['index', 'show', 'store', 'update', 'destroy'],
    ];

    protected static $routes = [
        'web' => [
            'create' => [['GET', 'HEAD'], '#p#/create'],
            'edit' => [['GET', 'HEAD'], '#p#/{modelId}'],
            'update' => [['PATCH', 'PUT'], '#p#/{modelId}'],
            'destroy' => [['DELETE'], '#p#/{modelId}'],
        ],
    ];

    /** @var array<string, string> */
    public static array $validationRules = [
        'service_id' => 'required|int|exists:services,id',
        'buried_name' => 'required|string',
        'buried_address' => 'nullable|string',
        'buried_zip' => 'nullable|zip',
        'buried_city' => 'nullable|string',
        'pronoun_set' => 'nullable|string',
        'text' => 'nullable|string',
        'type' => 'nullable|string',
        'relative_name' => 'nullable|string',
        'relative_address' => 'nullable|string',
        'relative_zip' => 'nullable|zip',
        'relative_city' => 'nullable|string',
        'relative_contact_data' => 'nullable|string',
        'wake_location' => 'nullable|string',
        'wake' => 'nullable|date_format:d.m.Y',
        'dob' => 'nullable|date_format:d.m.Y',
        'dod' => 'nullable|date_format:d.m.Y',
        'announcement' => 'nullable|date_format:d.m.Y',
        'appointment' => 'nullable|date_format:d.m.Y H:i',
        'spouse' => 'nullable|string',
        'parents' => 'nullable|string',
        'children' => 'nullable|string',
        'further_family' => 'nullable|string',
        'baptism' => 'nullable|string',
        'confirmation' => 'nullable|string',
        'undertaker' => 'nullable|string',
        'eulogies' => 'nullable|string',
        'notes' => 'nullable|string',
        'announcements' => 'nullable|string',
        'childhood' => 'nullable|string',
        'profession' => 'nullable|string',
        'family' => 'nullable|string',
        'further_life' => 'nullable|string',
        'faith' => 'nullable|string',
        'events' => 'nullable|string',
        'character' => 'nullable|string',
        'death' => 'nullable|string',
        'life' => 'nullable|string',
        'attending' => 'nullable|string',
        'quotes' => 'nullable|string',
        'spoken_name' => 'nullable|string',
        'professional_life' => 'nullable|string',
        'birth_place' => 'nullable|string',
        'death_place' => 'nullable|string',
        'processed' => 'nullable|integer|between:0,1',
        'needs_dimissorial' => 'nullable|integer|between:0,1',
        'dimissorial_issuer' => 'nullable|string',
        'dimissorial_requested' => 'nullable|date_format:d.m.Y',
        'dimissorial_received' => 'nullable|date_format:d.m.Y',
        'birth_name' => 'nullable|string',
        'appointment_address' => 'nullable|string',
        'baptism_date' => 'nullable|date_format:d.m.Y',
        'confirmation_date' => 'nullable|date_format:d.m.Y',
        'confirmation_text' => 'nullable|string',
        'wedding_date' => 'nullable|date_format:d.m.Y',
        'wedding_text' => 'nullable|string',
        'dod_spouse' => 'nullable|date_format:d.m.Y',
    ];

    public static $relationsForEditor = ['attachments', 'service.pastors', 'service.sermon'];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'service_id',
        'buried_name',
        'buried_address',
        'buried_zip',
        'buried_city',
        'pronoun_set',
        'text',
        'announcement',
        'type',
        'wake',
        'wake_location',
        'relative_name',
        'relative_address',
        'relative_zip',
        'relative_city',
        'relative_contact_data',
        'appointment',
        'dob',
        'dod',
        'spouse',
        'parents',
        'children',
        'further_family',
        'baptism',
        'confirmation',
        'undertaker',
        'eulogies',
        'notes',
        'announcements',
        'childhood',
        'profession',
        'family',
        'further_life',
        'faith',
        'events',
        'character',
        'death',
        'life',
        'attending',
        'quotes',
        'spoken_name',
        'professional_life',
        'birth_place',
        'death_place',
        'processed',
        'needs_dimissorial',
        'dimissorial_issuer',
        'dimissorial_requested',
        'dimissorial_received',
        'birth_name',
        'appointment_address',
        'baptism_date',
        'confirmation_date',
        'confirmation_text',
        'wedding_date',
        'wedding_text',
        'dod_spouse',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'buried_name' => EncryptedAttribute::class,
        'buried_address' => EncryptedAttribute::class,
        'buried_zip' => EncryptedAttribute::class,
        'buried_city' => EncryptedAttribute::class,
        'relative_name' => EncryptedAttribute::class,
        'relative_address' => EncryptedAttribute::class,
        'relative_zip' => EncryptedAttribute::class,
        'relative_city' => EncryptedAttribute::class,
        'relative_contact_data' => EncryptedAttribute::class,
        'spouse' => EncryptedAttribute::class,
        'parents' => EncryptedAttribute::class,
        'children' => EncryptedAttribute::class,
        'further_family' => EncryptedAttribute::class,
        'baptism' => EncryptedAttribute::class,
        'confirmation' => EncryptedAttribute::class,
        'eulogies' => EncryptedAttribute::class,
        'notes' => EncryptedAttribute::class,
        'announcements' => EncryptedAttribute::class,
        'childhood' => EncryptedAttribute::class,
        'profession' => EncryptedAttribute::class,
        'family' => EncryptedAttribute::class,
        'further_life' => EncryptedAttribute::class,
        'faith' => EncryptedAttribute::class,
        'events' => EncryptedAttribute::class,
        'character' => EncryptedAttribute::class,
        'death' => EncryptedAttribute::class,
        'life' => EncryptedAttribute::class,
        'attending' => EncryptedAttribute::class,
        'quotes' => EncryptedAttribute::class,
        'spoken_name' => EncryptedAttribute::class,
        'professional_life' => EncryptedAttribute::class,
        'birth_place' => EncryptedAttribute::class,
        'death_place' => EncryptedAttribute::class,
        'birth_name' => EncryptedAttribute::class,
        'announcement' => 'datetime',
        'wake' => 'datetime',
        'appointment' => 'datetime',
        'dob' => 'datetime',
        'dod' => 'datetime',
        'dimissorial_requested' => 'datetime',
        'dimissorial_received' => 'datetime',
        'baptism_date' => 'datetime',
        'confirmation_date' => 'datetime',
        'wedding_date' => 'datetime',
        'dod_spouse' => 'datetime',
    ];

    protected $appends = ['age', 'dimissorialUrl'];

    protected $with = ['attachments'];

    /**
     * @return string
     */
    public static function getVuePath(string $page)
    {
        return match ($page) {
            'editor' => 'Rites/FuneralEditor',
            default => parent::getVuePath($page),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function fillDefaults(): array
    {
        return [
            'buried_name' => '',
            'buried_address' => '',
            'buried_zip' => '',
            'buried_city' => '',
            'pronoun_set' => '',
            'text' => '',
            'type' => 'Erdbestattung',
            'relative_name' => '',
            'relative_address' => '',
            'relative_zip' => '',
            'relative_city' => '',
            'relative_contact_data' => '',
            'wake_location' => '',
            'spouse' => '',
            'parents' => '',
            'children' => '',
            'further_family' => '',
            'baptism' => '',
            'confirmation' => '',
            'undertaker' => '',
            'eulogies' => '',
            'notes' => '',
            'announcements' => '',
            'childhood' => '',
            'profession' => '',
            'family' => '',
            'further_life' => '',
            'faith' => '',
            'events' => '',
            'character' => '',
            'death' => '',
            'life' => '',
            'attending' => '',
            'quotes' => '',
            'spoken_name' => '',
            'professional_life' => '',
            'birth_place' => '',
            'death_place' => '',
            'processed' => 0,
            'needs_dimissorial' => 0,
            'dimissorial_issuer' => '',
            'birth_name' => '',
            'appointment_address' => '',
            'confirmation_text' => '',
            'wedding_text' => '',
        ];
    }

    /**
     * Liefert den Namen der verstorbenen Person als Anzeigebezeichnung.
     *
     * @return string Name der beerdigten Person oder leere Zeichenkette.
     */
    public function getLabelAttribute(): string
    {
        /** @var string|null $buriedName */
        $buriedName = $this->buried_name;

        return $buriedName ?: '';
    }

    /**
     * Return the comments visible to the authenticated user.
     *
     * @return mixed
     */
    public function commentsForCurrentUser()
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            return $this->comments()->where('private', 0);
        }

        return $this->commentsForUser($user);
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @param  mixed  $date  Raw date value.
     * @return void
     */
    public function setDobAttribute($date)
    {
        $this->attributes['dob'] = $this->normalizeDateAttribute($date);
    }

    /**
     * @param  mixed  $date  Raw date value.
     * @return void
     */
    public function setDodAttribute($date)
    {
        $this->attributes['dod'] = $this->normalizeDateAttribute($date);
    }

    /**
     * @param  mixed  $date  Raw date value.
     * @return void
     */
    public function setAnnouncementAttribute($date)
    {
        $this->attributes['announcement'] = $this->normalizeDateAttribute($date);
    }

    /**
     * @param  mixed  $date  Raw date value.
     * @return void
     */
    public function setWakeAttribute($date)
    {
        $this->attributes['wake'] = $this->normalizeDateAttribute($date);
    }

    /**
     * @param  mixed  $date  Raw date value.
     * @return void
     */
    public function setAppointmentAttribute($date)
    {
        $this->attributes['appointment'] = $this->normalizeDateTimeAttribute($date);
    }

    /**
     * @param  mixed  $date
     * @return Carbon|string|null
     */
    protected function normalizeDateAttribute($date)
    {
        if (($date === null) || ($date === '')) {
            return null;
        }

        if ($date instanceof Carbon) {
            return $date;
        }

        /** @var string $date */
        return Carbon::createFromFormat('d.m.Y', $date);
    }

    /**
     * @param  mixed  $date
     * @return Carbon|string|null
     */
    protected function normalizeDateTimeAttribute($date)
    {
        if (($date === null) || ($date === '')) {
            return null;
        }

        if ($date instanceof Carbon) {
            return $date;
        }

        /** @var string $date */
        return Carbon::createFromFormat('d.m.Y H:i', $date);
    }

    /**
     * @return int|string Age in years, or an empty string when unknown.
     */
    public function getAgeAttribute()
    {
        if ($this->dob !== null && $this->dod !== null) {
            return abs((int) $this->dod->diffInYears($this->dob));
        }

        return '';
    }

    /**
     * Preserve direct age() calls alongside the computed age attribute.
     *
     * @param  string  $method  Name of the called method.
     * @param  array<int, mixed>  $parameters  Arguments passed to the method.
     * @return mixed
     */
    public function __call($method, $parameters)
    {
        if ($method === 'age') {
            return $this->getAgeAttribute();
        }

        return parent::__call($method, $parameters);
    }

    /**
     * Generate a record for sync'ing to external calendars
     *
     * @return array[]|null
     */
    /**
     * @param  array<string, mixed>  $config  Event options.
     * @return array<string, mixed>
     */
    public function getAdditionalEvents($config = [])
    {
        /** @var string $buriedName */
        $buriedName = $this->buried_name;
        /** @var string $relativeContactData */
        $relativeContactData = $this->relative_contact_data;
        $records = [];
        $service = $this->service;
        $appointment = $this->appointment;
        if ($appointment !== null) {
            $records['funeral_prep_'.$this->id] = [
                'startDate' => $appointment->copy(),
                'endDate' => $appointment->copy()->addHour(),
                'title' => 'Trauergespräch '.$buriedName,
                'description' => '<p>'.($this->type ?? '').' am '.($service?->date?->format('d.m.Y') ?? '')
                    .' um '.($service?->timeText() ?? '').' ('.($service?->locationText() ?? '').')</p>'
                    .'<p><a href="'.route(
                        'funerals.edit',
                        $this->id
                    ).'">Bestattung im Pfarrplaner öffnen</a></p>'
                    .'<p>Kontakt: '.nl2br($relativeContactData).'</p>'
                    .AbstractSyncEngine::AUTO_WARNING,
                'location' => $this->appointment_address,
                'categories' => ['Pfarrplaner', 'Trauergespräch', 'Amtskalender: Seelsorge/Diakonie'],
            ];
        }

        if ((bool) ($config['include_rite_anniversaries'] ?? false)) {
            $date = $service?->date;
            if ($date === null) {
                return $records;
            }

            $records['funeral_anniversary_'.$this->id] = [
                'startDate' => $date->copy()->addYears(1),
                'endDate' => $date->copy()->addYears(1),
                'title' => '1. Jahrestag der Beerdigung von '.$buriedName,
                'description' => '<p>'.($this->type ?? '').' am '.$date->format('d.m.Y')
                    .' um '.($service->timeText() ?? '').' ('.($service->locationText() ?? '').')</p>'
                    .'<p><a href="'.route('funerals.edit', $this->id).'">Bestattung im Pfarrplaner öffnen</a></p>'
                    .'<p>Kontakt: '.nl2br($relativeContactData).'</p>'
                    .AbstractSyncEngine::AUTO_WARNING,
                'location' => $this->appointment_address,
                'categories' => ['Pfarrplaner', 'Jahrestag Beerdigung'],
                'isAllDayEvent' => true,
                'freeBusy' => AbstractCalendarItem::STATUS_FREE,
            ];
        }

        return $records;
    }

    /**
     * Get the signed url for an online dimissorial
     *
     * @return string
     */
    public function getDimissorialUrlAttribute()
    {
        return URL::signedRoute('dimissorial.show', ['type' => 'beerdigung', 'id' => $this->id]);
    }

    /**
     * Get all calendar items related to this service for CalDAV
     *
     * @param  bool  $includeAlternate  Include alternate calendar items
     * @param  bool  $includeRiteAnniversaries  Include one-year anniversary for rites
     * @return list<DAVCalendarItem>
     */
    public function getCalendarItems(bool $includeAlternate, bool $includeRiteAnniversaries): array
    {
        $items = [];
        if ($includeAlternate && ($this->appointment !== null)) {
            $items[] = $this->getCalendarItem('prep');
        }
        if ($includeRiteAnniversaries) {
            $items[] = $this->getCalendarItem('anniv');
        }

        return $items;
    }

    /**
     * Get a single calendar item related to this service for CalDAV
     */
    public function getCalendarItem(string $itemType): DAVCalendarItem
    {
        /** @var string $buriedName */
        $buriedName = $this->buried_name;
        /** @var string|null $type */
        $type = $this->type;
        /** @var string $relativeContactData */
        $relativeContactData = $this->relative_contact_data;
        /** @var string|null $relativeAddress */
        $relativeAddress = $this->relative_address;
        $service = $this->service;
        switch ($itemType) {
            case 'prep':
                $appointment = $this->appointment;
                if ($appointment === null) {
                    throw new \InvalidArgumentException('Funeral appointment is missing.');
                }

                return new DAVCalendarItem(
                    $this,
                    'Trauergespräch '.$buriedName,
                    $appointment->copy(),
                    $appointment->copy()->addHour(),
                    $this->appointment_address ?? '',
                    ($type ?? '').' am '.($service?->date?->format('d.m.Y') ?? '')
                    .' um '.($service?->timeText() ?? '').' ('.($service?->locationText() ?? '').")\n"
                    .'Bestattung im Pfarrplaner öffnen: '
                    .route('funerals.edit', $this->id)
                    ."\nKontakt: ".$relativeContactData."\n\n".DAVCalendarItem::AUTO_WARNING,
                    'prep',
                    ['busyStatus' => 'BUSY'],
                    ['Trauergespräch', 'Amtskalender: Seelsorge/Diakonie']
                );
            case 'anniv':
                $date = $service?->date;
                if ($date === null) {
                    throw new \InvalidArgumentException('Funeral service date is missing.');
                }

                return new DAVCalendarItem(
                    $this,
                    '1. Jahrestag der Beerdigung von '.$buriedName,
                    $date->copy()->addYears(1),
                    $date->copy()->addYears(1)->addDays(1)->startOfDay(),
                    $relativeAddress ?? '',
                    ($type ?? '').' am '.$date->format('d.m.Y')
                    .' um '.($service->timeText() ?? '').' ('.($service->locationText() ?? '')
                    .")\nBestattung im Pfarrplaner öffnen:  "
                    .route('funerals.edit', $this->id)
                    ."\nKontakt: ".$relativeContactData."\n\n".DAVCalendarItem::AUTO_WARNING,
                    'anniv',
                    ['allDay' => true, 'busy' => false, 'busyStatus' => 'FREE'],
                    ['Jahrestag Beerdigung']
                );
        }

        throw new \InvalidArgumentException("Unknown funeral calendar item type: {$itemType}");
    }
}
