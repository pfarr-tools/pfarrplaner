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

namespace App\Models\Seating;

use App\Casts\EncryptedAttribute;
use App\Models\Service;
use App\Traits\HasAttributeLabels;
use Database\Factories\Seating\BookingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Verwaltet eine Anmeldung zu einem Gottesdienst mit Sitzplatzangaben.
 *
 * Das Modell hält Namen und Kontaktdaten der angemeldeten Person, die
 * gewünschte Platzzahl sowie Angaben zu festen Plätzen und Sitzplatz-
 * überschreibungen. Es gehört zur Fachdomäne der Sitzplatzverwaltung.
 */
class Booking extends Model
{
    use HasAttributeLabels;

    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    protected $guarded = [];

    protected $appends = ['label'];

    protected $fillable = [
        'service_id',
        'code',
        'name',
        'first_name',
        'contact',
        'number',
        'fixed_seat',
        'override_seats',
        'override_split',
        'email',
    ];

    protected $casts = [
        'name' => EncryptedAttribute::class,
        'first_name' => EncryptedAttribute::class,
        'contact' => EncryptedAttribute::class,
        'email' => EncryptedAttribute::class,
    ];

    /**
     * The "booting" method of the model.
     *
     * @return void
     */
    protected static function boot()
    {
        parent::boot();
        static::addGlobalScope('order', function (Builder $builder) {
            $builder->orderBy('number', 'desc');
        });
    }

    /**
     * Liefert die Anzeigebezeichnung einer Anmeldung.
     *
     * Nachname und Vorname werden zusammengeführt; fehlende Werte werden
     * übersprungen.
     *
     * @return string Anzeigebezeichnung der angemeldeten Person.
     */
    public function getLabelAttribute(): string
    {
        $name = is_scalar($this->name) ? (string) $this->name : '';
        $firstName = is_scalar($this->first_name) ? (string) $this->first_name : '';

        return trim($name.($firstName !== '' ? ', '.$firstName : ''));
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * Erzeugt einen kurzen Buchungscode für eine Anmeldung.
     *
     * @return string Sechsstellige hexadezimale Kennung.
     */
    public static function createCode(): string
    {
        return str_pad(dechex(rand(0x100000, 0xFFFFFF)), 6, '0', STR_PAD_LEFT);
    }
}
