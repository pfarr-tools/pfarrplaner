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
 * Zeitlich gültiger Pfarrbezirk mit Organisations- und Personen zuordnungen.
 *
 * @property int $id
 * @property string $uuid
 * @property string $type
 * @property string $name
 * @property CarbonInterface|null $valid_from
 * @property CarbonInterface|null $valid_to
 * @property int|null $legacy_parish_id
 */
class District extends Model
{
    use HasAttributeLabels;

    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    protected $appends = ['label'];

    /** @var list<string> */
    protected $fillable = ['uuid', 'type', 'name', 'valid_from', 'valid_to', 'legacy_parish_id'];

    /** @var array<string, string> */
    protected $casts = ['valid_from' => 'date', 'valid_to' => 'date'];

    /**
     * Ergänzt eine stabile UUID beim Anlegen.
     */
    protected static function booted(): void
    {
        static::creating(function (District $district): void {
            if (! is_string($district->uuid) || $district->uuid === '') {
                $district->uuid = (string) Str::uuid();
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
     * @return BelongsTo<Parish, $this>
     */
    public function legacyParish(): BelongsTo
    {
        return $this->belongsTo(Parish::class, 'legacy_parish_id');
    }

    /**
     * @return BelongsToMany<Organization, $this>
     */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class)->withPivot(['role', 'valid_from', 'valid_to'])->withTimestamps();
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot(['role', 'valid_from', 'valid_to'])->withTimestamps();
    }

    /**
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
}
