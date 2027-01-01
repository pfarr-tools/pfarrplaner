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

namespace App\Models\Calendar;

use App\Calendar\Data\CalendarEntryData;
use App\Calendar\Enums\CalendarEntryStatus;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Tag;
use App\Traits\HasAttributeLabels;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/**
 * Persistierter Eintrag des Calendar Read Models.
 *
 * Der Eintrag ist ausschließlich eine rekonstruierbare Projektion fachlicher
 * Quellen. Eindeutigkeit besteht über Quelltyp, Quell-ID und Quellschlüssel;
 * eine UUID bleibt über Reprojektionen stabil.
 *
 * @property int $id
 * @property string $uuid
 * @property string $source_type
 * @property string $source_id
 * @property string $source_key
 * @property string $type
 * @property string $title
 * @property string|null $description
 * @property string|null $location
 * @property CarbonInterface $starts_at
 * @property CarbonInterface $ends_at
 * @property bool $all_day
 * @property string $timezone
 * @property CalendarEntryStatus $status
 * @property bool $busy
 * @property CalendarEntryVisibility $visibility
 * @property list<string>|null $categories
 * @property array<string, mixed>|null $metadata
 * @property string|null $series_uuid
 * @property string|null $recurrence_id
 * @property bool $is_exception
 * @property string $content_hash
 * @property int $revision
 */
class CalendarEntry extends Model
{
    use HasAttributeLabels;

    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    protected $appends = ['label'];

    /** @var list<string> */
    protected $fillable = [
        'uuid',
        'source_type',
        'source_id',
        'source_key',
        'type',
        'title',
        'description',
        'location',
        'starts_at',
        'ends_at',
        'all_day',
        'timezone',
        'status',
        'busy',
        'visibility',
        'categories',
        'metadata',
        'series_uuid',
        'recurrence_id',
        'is_exception',
        'content_hash',
        'revision',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'all_day' => 'boolean',
        'busy' => 'boolean',
        'is_exception' => 'boolean',
        'categories' => 'array',
        'metadata' => 'array',
        'revision' => 'integer',
        'status' => CalendarEntryStatus::class,
        'visibility' => CalendarEntryVisibility::class,
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'source_key' => '',
        'timezone' => 'Europe/Berlin',
        'status' => 'confirmed',
        'busy' => true,
        'visibility' => 'private',
        'is_exception' => false,
        'revision' => 1,
    ];

    /**
     * Ergänzt eine stabile UUID beim Anlegen.
     */
    protected static function booted(): void
    {
        static::creating(function (CalendarEntry $entry): void {
            if (! is_string($entry->uuid) || $entry->uuid === '') {
                $entry->uuid = (string) Str::uuid();
            }
            if ($entry->source_key === '') {
                $entry->source_key = '';
            }
        });
    }

    /**
     * Liefert den Anzeigenamen des Eintrags für gemeinsame UI-Kontexte.
     */
    public function getLabelAttribute(): string
    {
        return $this->title;
    }

    /**
     * Übernimmt eine typisierte DTO in das Modell, ohne die UUID zu verändern.
     */
    public function applyData(CalendarEntryData $data): self
    {
        $attributes = $data->toAttributes();
        if (! is_string($this->uuid) || $this->uuid === '') {
            $this->uuid = (string) Str::uuid();
        }
        $this->fill($attributes);

        return $this;
    }

    /**
     * Exportiert den aktuellen Eintrag als typisierte DTO.
     */
    public function toCalendarEntryData(): CalendarEntryData
    {
        return CalendarEntryData::fromArray([
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'source_key' => $this->source_key,
            'type' => $this->type,
            'title' => $this->title,
            'description' => $this->description ?? '',
            'location' => $this->location ?? '',
            'starts_at' => $this->starts_at,
            'ends_at' => $this->ends_at,
            'all_day' => $this->all_day,
            'timezone' => $this->timezone,
            'status' => $this->status,
            'busy' => $this->busy,
            'visibility' => $this->visibility,
            'categories' => $this->categories ?? [],
            'metadata' => $this->metadata ?? [],
            'series_uuid' => $this->series_uuid,
            'recurrence_id' => $this->recurrence_id,
            'is_exception' => $this->is_exception,
        ]);
    }

    /**
     * @param  Builder<static>  $query  Zu filternde Abfrage.
     * @return Builder<static>
     */
    public function scopeBetween(Builder $query, CarbonInterface $start, CarbonInterface $end): Builder
    {
        return $query->where('starts_at', '<', $end)->where('ends_at', '>', $start);
    }

    /**
     * @param  Builder<static>  $query  Zu filternde Abfrage.
     * @return Builder<static>
     */
    public function scopeVisible(Builder $query, CalendarEntryVisibility $visibility): Builder
    {
        return $query->where('visibility', $visibility->value);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    /**
     * @return BelongsToMany<City, $this>
     */
    public function cities(): BelongsToMany
    {
        return $this->belongsToMany(City::class)->withTimestamps();
    }

    /**
     * @return BelongsToMany<Location, $this>
     */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class)->withTimestamps();
    }

    /**
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->withTimestamps();
    }
}
