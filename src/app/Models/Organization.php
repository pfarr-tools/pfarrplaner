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

namespace App\Models;

use App\Models\People\User;
use App\Models\Places\City;
use App\Traits\HasAttributeLabels;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/**
 * Stabile Organisationseinheit mit datierten Zuständigkeiten.
 *
 * @property int $id
 * @property string $uuid
 * @property string $type
 * @property string $name
 * @property string|null $legal_name
 * @property CarbonInterface|null $valid_from
 * @property CarbonInterface|null $valid_to
 * @property int|null $successor_organization_id
 * @property int|null $legacy_city_id
 */
class Organization extends Model
{
    use HasAttributeLabels;

    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    /** @var list<string> */
    protected $appends = ['label'];

    protected $fillable = [
        'uuid',
        'type',
        'name',
        'legal_name',
        'valid_from',
        'valid_to',
        'successor_organization_id',
        'legacy_city_id',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'valid_from' => 'date',
        'valid_to' => 'date',
    ];

    /**
     * Ergänzt eine stabile UUID beim Anlegen.
     */
    protected static function booted(): void
    {
        static::creating(function (Organization $organization): void {
            if (! is_string($organization->uuid) || $organization->uuid === '') {
                $organization->uuid = (string) Str::uuid();
            }
        });
    }

    /**
     * Liefert den Namen als Anzeigenamen.
     */
    public function getLabelAttribute(): string
    {
        return $this->name;
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function legacyCity(): BelongsTo
    {
        return $this->belongsTo(City::class, 'legacy_city_id');
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function successor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'successor_organization_id');
    }

    /**
     * @return BelongsToMany<Organization, $this>
     */
    public function parents(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'organization_relations', 'child_organization_id', 'parent_organization_id')
            ->withPivot(['relation_type', 'valid_from', 'valid_to'])->withTimestamps();
    }

    /**
     * @return BelongsToMany<Organization, $this>
     */
    public function children(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'organization_relations', 'parent_organization_id', 'child_organization_id')
            ->withPivot(['relation_type', 'valid_from', 'valid_to'])->withTimestamps();
    }

    /**
     * @return BelongsToMany<District, $this>
     */
    public function districts(): BelongsToMany
    {
        return $this->belongsToMany(District::class)->withPivot(['role', 'valid_from', 'valid_to'])->withTimestamps();
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot(['role', 'valid_from', 'valid_to'])->withTimestamps();
    }

    /**
     * Filtert auf zum Stichtag gültige Organisationen.
     *
     * @param  Builder<static>  $query  Zu filternde Abfrage.
     * @return Builder<static>
     */
    public function scopeActiveAt(Builder $query, CarbonInterface $date): Builder
    {
        $day = $date->toDateString();

        return $query->where(static function (Builder $inner) use ($day): void {
            $inner->whereNull('valid_from')->orWhereDate('valid_from', '<=', $day);
        })->where(static function (Builder $inner) use ($day): void {
            $inner->whereNull('valid_to')->orWhereDate('valid_to', '>=', $day);
        });
    }

    /**
     * Liefert die Organisation zu einer Legacy-Gemeinde.
     */
    public static function forCity(City $city): ?self
    {
        $organization = self::query()->where('legacy_city_id', $city->id)->first();

        return $organization instanceof self ? $organization : null;
    }
}
