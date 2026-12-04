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

use App\Calendars\SyncEngines\AbstractSyncEngine;
use App\Casts\EncryptedAttribute;
use App\DAV\DAVCalendarItem;
use App\DAV\HasDAVCalendarItems;
use App\Models\AbstractModel;
use App\Models\Service;
use App\Traits\HasAttachmentsTrait;
use App\Traits\HasCityScopes;
use App\Traits\HasCommentsTrait;
use App\Traits\TracksDeletedByTrait;
use Database\Factories\Rites\BaptismFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\URL;

/**
 * Class Baptism
 */
class Baptism extends AbstractModel implements HasDAVCalendarItems
{
    /** @use HasFactory<BaptismFactory> */
    use HasAttachmentsTrait, HasCityScopes, HasCommentsTrait, HasFactory, SoftDeletes, TracksDeletedByTrait;

    protected static string $prefix = 'baptism';

    protected static string $prefixPlural = 'baptisms';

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

    public static array $validationRules = [
        'service' => 'nullable|exists:services,id',
        'service_id' => 'nullable|exists:services,id',
        'candidate_name' => 'required|string',
        'candidate_email' => 'nullable|email',
        'candidate_address' => 'nullable|string',
        'candidate_zip' => 'nullable|string',
        'candidate_city' => 'nullable|string',
        'candidate_phone' => 'nullable|string',
        'pronoun_set' => 'nullable|string',
        'city_id' => 'required|integer|exists:cities,id',
        'first_contact_on' => 'nullable|date_format:d.m.Y',
        'first_contact_with' => 'nullable|string',
        'appointment' => 'nullable|date_format:d.m.Y H:i',
        'registered' => 'nullable|integer|between:0,1',
        'signed' => 'nullable|integer|between:0,1',
        'docs_ready' => 'nullable|integer|between:0,1',
        'docs_where' => 'nullable|string',
        'text' => 'nullable|string',
        'notes' => 'nullable|string',
        'processed' => 'nullable|integer|between:0,1',
        'needs_dimissorial' => 'nullable|integer|between:0,1',
        'dimissorial_issuer' => 'nullable|string',
        'dimissorial_requested' => 'nullable|date_format:d.m.Y',
        'dimissorial_received' => 'nullable|date_format:d.m.Y',
        'dob' => 'nullable|date_format:d.m.Y',
        'birth_place' => 'nullable|string',
    ];

    public static $relationsForEditor = ['attachments'];

    /** @var list<string> */
    protected $fillable = [
        'service_id',
        'candidate_name',
        'candidate_address',
        'candidate_zip',
        'candidate_city',
        'candidate_email',
        'candidate_phone',
        'pronoun_set',
        'first_contact_with',
        'first_contact_on',
        'registered',
        'signed',
        'appointment',
        'docs_ready',
        'docs_where',
        'city_id',
        'text',
        'notes',
        'processed',
        'needs_dimissorial',
        'dimissorial_issuer',
        'dimissorial_requested',
        'dimissorial_received',
        'dob',
        'birth_place',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'candidate_name' => EncryptedAttribute::class,
        'candidate_address' => EncryptedAttribute::class,
        'candidate_city' => EncryptedAttribute::class,
        'candidate_email' => EncryptedAttribute::class,
        'candidate_phone' => EncryptedAttribute::class,
        'text' => EncryptedAttribute::class,
        'birth_place' => EncryptedAttribute::class,
        'first_contact_on' => 'datetime',
        'appointment' => 'datetime',
        'dimissorial_requested' => 'datetime',
        'dimissorial_received' => 'datetime',
    ];

    protected $with = ['attachments'];

    protected $appends = ['hasRegistrationForm', 'dimissorialUrl'];

    /**
     * @return string
     */
    public static function getVuePath(string $page)
    {
        return match ($page) {
            'editor' => 'Rites/BaptismEditor',
            default => parent::getVuePath($page),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function fillDefaults(): array
    {
        return [
            'candidate_name' => '',
            'candidate_address' => '',
            'candidate_zip' => '',
            'candidate_city' => '',
            'candidate_email' => '',
            'candidate_phone' => '',
            'first_contact_with' => '',
            'registered' => 0,
            'signed' => 0,
            'docs_ready' => 0,
            'docs_where' => '',
            'text' => '',
            'notes' => '',
            'processed' => 0,
        ];
    }

    /**
     * Liefert den Namen der tauffähigen Person als Anzeigebezeichnung.
     *
     * @return string Kandidatenname oder leere Zeichenkette.
     */
    public function getLabelAttribute(): string
    {
        /** @var string|null $candidateName */
        $candidateName = $this->candidate_name;

        return $candidateName ?: '';
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return bool
     */
    public function getHasRegistrationFormAttribute()
    {
        $found = false;
        foreach ($this->attachments as $attachment) {
            $found = $found || ($attachment->title == 'Anmeldeformular');
        }

        return $found;
    }

    /**
     * Generate a record for sync'ing to external calendars
     *
     * @param  array<string, mixed>  $config  Event options.
     * @return array<string, array<string, mixed>>|null
     */
    public function getAdditionalEvents(array $config = [])
    {
        if ($this->appointment === null) {
            return null;
        }

        $service = $this->service;
        $serviceDate = $service?->date;
        if ($service === null || $serviceDate === null) {
            return null;
        }

        $key = 'baptism_prep_'.$this->id;

        /** @var string $candidateName */
        $candidateName = $this->candidate_name;
        /** @var string|null $candidatePhone */
        $candidatePhone = $this->candidate_phone;
        /** @var string|null $candidateEmail */
        $candidateEmail = $this->candidate_email;
        /** @var list<string> $contacts */
        $contacts = [];
        if (($candidatePhone ?? '') !== '') {
            $contacts[] = $candidatePhone;
        }
        if (($candidateEmail ?? '') !== '') {
            $contacts[] = $candidateEmail;
        }

        /** @var string|null $candidateAddress */
        $candidateAddress = $this->candidate_address;
        /** @var string|null $candidateZip */
        $candidateZip = $this->candidate_zip;
        /** @var string|null $candidateCity */
        $candidateCity = $this->candidate_city;

        $record = [
            'startDate' => $this->appointment->copy(),
            'endDate' => $this->appointment->copy()->addHour(),
            'title' => 'Taufgespräch '.$candidateName,
            'description' => '<p>Taufe am '.$serviceDate->format('d.m.Y').' um '.$service->timeText(
            ).' ('.$service->locationText().')</p>'
                .'<p><a href="'.route('baptisms.edit', $this->id).'">Taufe im Pfarrplaner öffnen</a></p>'
                .(count($contacts) > 0 ? '<p>Kontakt: '.implode(', ', $contacts).'</p>' : '')
                .AbstractSyncEngine::AUTO_WARNING,
            'location' => ($candidateAddress ?? '').', '.($candidateZip ?? '').' '.($candidateCity ?? ''),
            'categories' => ['Pfarrplaner', 'Taufgespräch', 'Amtskalender: Amtshandlungen'],
            'allDay' => true,
        ];

        return [$key => $record];
    }

    /**
     * Get the signed url for an online dimissorial
     *
     * @return string
     */
    public function getDimissorialUrlAttribute()
    {
        return URL::signedRoute('dimissorial.show', ['type' => 'taufe', 'id' => $this->id]);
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
        $service = $this->service;
        $serviceDate = $service?->date;
        if ($service === null || $serviceDate === null) {
            throw new \InvalidArgumentException('Taufe ohne Gottesdienst kann keinen Kalendereintrag erzeugen.');
        }

        /** @var string $candidateName */
        $candidateName = $this->candidate_name;
        /** @var string $candidatePhone */
        $candidatePhone = $this->candidate_phone;
        /** @var string $candidateEmail */
        $candidateEmail = $this->candidate_email;
        /** @var string $appointmentAddress */
        $appointmentAddress = $this->appointment_address ?? '';
        /** @var string|null $candidateAddress */
        $candidateAddress = $this->candidate_address;

        $description = 'Taufe am '.$serviceDate->format('d.m.Y').' um '.$service->timeText(
        ).' ('.$service->locationText().")\n\n"
            .'Taufe im Pfarrplaner öffnen: '
            .route('baptisms.edit', $this->id)
            ."\n\nKontakt:\n"
            .trim(' - '.$candidateName.': '.$candidatePhone.' '.$candidateEmail)."\n"
            ."\n\n".DAVCalendarItem::AUTO_WARNING;

        switch ($itemType) {
            case 'prep':
                $appointment = $this->appointment;
                if ($appointment === null) {
                    throw new \InvalidArgumentException('Taufgespräch-Termin fehlt.');
                }

                return new DAVCalendarItem(
                    $this,
                    'Taufgespräch '.$candidateName,
                    $appointment->copy(),
                    $appointment->copy()->addHour(),
                    $appointmentAddress,
                    $description,
                    'prep',
                    ['busyStatus' => 'BUSY'],
                    ['Taufgespräch', 'Amtskalender: Amtshandlungen']
                );
            case 'anniv':
                return new DAVCalendarItem(
                    $this,
                    '1. Jahrestag der Taufe von '.$candidateName,
                    $serviceDate->copy()->addYears(1),
                    $serviceDate->copy()->addYears(1)->addDays(1)->startOfDay(),
                    $candidateAddress ?? '',
                    $description,
                    'anniv',
                    ['allDay' => true, 'busy' => false, 'busyStatus' => 'FREE'],
                    ['Jahrestag Taufe']
                );
        }

        throw new \InvalidArgumentException("Unknown baptism calendar item type: {$itemType}");
    }
}
