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

use App\Models\People\User;
use App\Traits\HasAttributeLabels;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Gespeicherte, wiederverwendbare Kalenderdefinition.
 *
 * Die Filterdefinition ist unabhängig von externen Zugriffsverbindungen und
 * kann von Webansicht, CalDAV und ICS-Export gemeinsam genutzt werden. Die
 * Ressourcenidentität hängt am stabilen Slug/UUID, nicht am Titel.
 *
 * @property int $id
 * @property string $uuid
 * @property int|null $owner_id
 * @property string $slug
 * @property string $title
 * @property string|null $color
 * @property string|null $description
 * @property string $visibility
 * @property array<string, mixed> $filters
 */
class CalendarDefinition extends Model
{
    use HasAttributeLabels;

    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    protected $appends = ['label'];

    /** @var list<string> */
    protected $fillable = [
        'uuid',
        'owner_id',
        'slug',
        'title',
        'color',
        'description',
        'visibility',
        'filters',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'filters' => 'array',
    ];

    /**
     * Ergänzt UUID und eindeutigen Slug beim Anlegen.
     */
    protected static function booted(): void
    {
        static::creating(function (CalendarDefinition $definition): void {
            if (! is_string($definition->uuid) || $definition->uuid === '') {
                $definition->uuid = (string) Str::uuid();
            }
            if (! is_string($definition->slug) || $definition->slug === '') {
                $definition->slug = self::uniqueSlug($definition);
            }
        });
    }

    /**
     * Liefert den Titel als Anzeigenamen.
     */
    public function getLabelAttribute(): string
    {
        return $this->title;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * Liefert einen Filterwert aus der Definition.
     */
    public function filter(string $key, mixed $default = null): mixed
    {
        return $this->filters[$key] ?? $default;
    }

    /**
     * Prüft einen booleschen Filterwert.
     */
    public function flag(string $key): bool
    {
        return (bool) $this->filter($key, false);
    }

    /**
     * Liefert die Verbindungsart für eine Gemeinde aus der Filterdefinition.
     */
    public function connectionTypeForCity(int|string $cityId): int
    {
        $cities = $this->filter('cities', []);
        if (! is_array($cities)) {
            return 0;
        }
        foreach ($cities as $city) {
            if (! is_array($city) || ! isset($city['city_id'])) {
                continue;
            }
            $configuredId = $city['city_id'];
            if (is_scalar($configuredId) && (string) $configuredId === (string) $cityId) {
                $type = $city['connection_type'] ?? 0;

                return is_numeric($type) ? (int) $type : 0;
            }
        }

        return 0;
    }

    /**
     * Erzeugt einen pro Eigentümer eindeutigen Slug aus dem Titel.
     */
    public static function uniqueSlug(self $definition): string
    {
        $base = Str::slug($definition->title);
        if ($base === '') {
            $base = 'kalender';
        }
        $slug = $base;
        $suffix = 2;
        while (self::query()
            ->where('owner_id', $definition->owner_id)
            ->where('slug', $slug)
            ->when($definition->exists, static fn (Builder $query): Builder => $query->whereKeyNot($definition->id))
            ->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
