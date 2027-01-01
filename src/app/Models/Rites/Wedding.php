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
use App\Models\Service;
use App\Traits\HasAttachmentsTrait;
use App\Traits\HasAttributeLabels;
use App\Traits\HasCommentsTrait;
use App\Traits\TracksDeletedByTrait;
use Database\Factories\Rites\WeddingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\URL;

/**
 * Class Wedding
 */
class Wedding extends Model
{
    /** @use HasFactory<WeddingFactory> */
    use HasAttachmentsTrait, HasCommentsTrait, HasFactory, SoftDeletes, TracksDeletedByTrait;

    use HasAttributeLabels;

    /** @var list<string> */
    protected $fillable = [
        'service_id',
        'spouse1_name',
        'spouse1_birth_name',
        'spouse1_email',
        'spouse1_phone',
        'pronoun_set1',
        'spouse2_name',
        'spouse2_birth_name',
        'spouse2_email',
        'spouse2_phone',
        'pronoun_set2',
        'appointment',
        'text',
        'registered',
        'registration_document',
        'signed',
        'docs_ready',
        'docs_where',
        'spouse1_dob',
        'spouse1_address',
        'spouse1_zip',
        'spouse1_city',
        'spouse1_needs_dimissorial',
        'spouse1_dimissorial_issuer',
        'spouse1_dimissorial_requested',
        'spouse1_dimissorial_received',
        'spouse2_dob',
        'spouse2_address',
        'spouse2_zip',
        'spouse2_city',
        'spouse2_needs_dimissorial',
        'spouse2_dimissorial_issuer',
        'spouse2_dimissorial_requested',
        'spouse2_dimissorial_received',
        'needs_permission',
        'permission_requested',
        'permission_received',
        'notes',
        'music',
        'gift',
        'flowers',
        'docs_format',
        'processed',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'spouse1_name' => EncryptedAttribute::class,
        'spouse1_birth_name' => EncryptedAttribute::class,
        'spouse1_email' => EncryptedAttribute::class,
        'spouse1_phone' => EncryptedAttribute::class,
        'spouse2_name' => EncryptedAttribute::class,
        'spouse2_birth_name' => EncryptedAttribute::class,
        'spouse2_email' => EncryptedAttribute::class,
        'spouse2_phone' => EncryptedAttribute::class,
        'spouse1_address' => EncryptedAttribute::class,
        'spouse1_zip' => EncryptedAttribute::class,
        'spouse1_city' => EncryptedAttribute::class,
        'spouse2_address' => EncryptedAttribute::class,
        'spouse2_zip' => EncryptedAttribute::class,
        'spouse2_city' => EncryptedAttribute::class,
        'notes' => EncryptedAttribute::class,
        'appointment' => 'datetime',
        'spouse1_dob' => 'datetime',
        'spouse2_dob' => 'datetime',
        'spouse1_dimissorial_requested' => 'datetime',
        'spouse1_dimissorial_received' => 'datetime',
        'spouse2_dimissorial_requested' => 'datetime',
        'spouse2_dimissorial_received' => 'datetime',
        'permission_requested' => 'datetime',
        'permission_received' => 'datetime',
    ];

    protected $with = ['attachments'];

    protected $appends = ['spouse1DimissorialUrl', 'spouse2DimissorialUrl'];

    /**
     * Liefert die Namen des Ehepaares als Anzeigebezeichnung.
     *
     * @return string Beide Namen, getrennt durch einen Schrägstrich.
     */
    public function getLabelAttribute(): string
    {
        /** @var string|null $spouse1Name */
        $spouse1Name = $this->spouse1_name;
        /** @var string|null $spouse2Name */
        $spouse2Name = $this->spouse2_name;

        return trim(($spouse1Name ?? '').' / '.($spouse2Name ?? ''), ' /');
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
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
        if ($service === null) {
            return null;
        }
        $records = [];

        /** @var string|null $spouse1Name */
        $spouse1Name = $this->spouse1_name;
        /** @var string|null $spouse1Phone */
        $spouse1Phone = $this->spouse1_phone;
        /** @var string|null $spouse1Email */
        $spouse1Email = $this->spouse1_email;
        /** @var string|null $spouse2Name */
        $spouse2Name = $this->spouse2_name;
        /** @var string|null $spouse2Phone */
        $spouse2Phone = $this->spouse2_phone;
        /** @var string|null $spouse2Email */
        $spouse2Email = $this->spouse2_email;

        $description = '<p>Trauung am '.$service->trueDate()->format('d.m.Y').' um '.$service->timeText(
        ).' ('.$service->locationText().')</p>'
            .'<p><a href="'.route('weddings.edit', $this->id).'">Trauung im Pfarrplaner öffnen</a></p>'
            .'<p>Kontakt:<br />'
            .trim(' - '.($spouse1Name ?? '').': '.($spouse1Phone ?? '').' '.($spouse1Email ?? '')).'<br />'
            .trim(' - '.($spouse2Name ?? '').': '.($spouse2Phone ?? '').' '.($spouse2Email ?? ''))
            .'</p>'
            .AbstractSyncEngine::AUTO_WARNING;

        $records['wedding_prep_'.$this->id] = [
            'startDate' => $this->appointment->copy(),
            'endDate' => $this->appointment->copy()->addHour(),
            'title' => 'Traugespräch '.($spouse1Name ?? '').' / '.($spouse2Name ?? ''),
            'description' => $description,
            'location' => '',
            'categories' => ['Pfarrplaner', 'Traugespräch', 'Amtskalender: Amtshandlungen'],
        ];
        if ((bool) ($config['include_rite_anniversaries'] ?? false)) {
            $records['wedding_anniversary_'.$this->id] = [
                'startDate' => $service->trueDate()->copy()->addYears(1),
                'endDate' => $service->trueDate()->copy()->addYears(1),
                'title' => '1. Jahrestag der Trauung von '.($spouse1Name ?? '').' / '.($spouse2Name ?? ''),
                'description' => $description,
                'location' => '',
                'categories' => ['Pfarrplaner', 'Traugespräch', 'Amtskalender: Amtshandlungen'],
                'isAllDayEvent' => true,
                'freeBusy' => AbstractCalendarItem::STATUS_FREE,
            ];
        }

        return $records;
    }

    /**
     * Erzeugt die signierte URL zur Entlassungsurkunde der ersten Eheperson.
     *
     * @return string Signierte URL für die Trauung und Eheperson 1.
     */
    public function getSpouse1DimissorialUrlAttribute(): string
    {
        return URL::signedRoute('dimissorial.show', ['type' => 'trauung', 'id' => $this->id, 'spouse' => 1]);
    }

    /**
     * Erzeugt die signierte URL zur Entlassungsurkunde der zweiten Eheperson.
     *
     * @return string Signierte URL für die Trauung und Eheperson 2.
     */
    public function getSpouse2DimissorialUrlAttribute(): string
    {
        return URL::signedRoute('dimissorial.show', ['type' => 'trauung', 'id' => $this->id, 'spouse' => 2]);
    }
}
