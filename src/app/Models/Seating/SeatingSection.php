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

use App\Models\AbstractModel;
use App\Models\Location;
use App\Seating\RowBasedSeatingModel;
use Database\Factories\Seating\SeatingSectionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Verwaltet einen Sitzplatzbereich eines Veranstaltungsorts.
 *
 * Ein Bereich fasst mehrere Reihen zusammen und legt über das Sitzplatzmodell
 * fest, wie Plätze verteilt werden. Er gehört zur Fachdomäne der
 * Sitzplatzverwaltung.
 */
class SeatingSection extends AbstractModel
{
    /** @use HasFactory<SeatingSectionFactory> */
    use HasFactory;

    protected static string $path = '';

    protected static string $prefix = 'bereich';

    protected static string $prefixPlural = 'bereiche';

    public static array $exceptRoutes = [
        'web' => ['index', 'show', 'create', 'edit', 'store', 'update', 'destroy'],
        'api' => ['show'],
    ];

    protected static $routes = [
        'web' => [
            'create' => [['GET', 'HEAD'], 'admin/ort/{location}/bereich'],
            'edit' => [['GET', 'HEAD'], 'admin/bereich/{modelId}'],
            'store' => [['POST'], 'admin/bereich'],
            'update' => [['PATCH', 'PUT'], 'admin/bereich/{modelId}'],
            'destroy' => [['DELETE'], 'admin/bereich/{modelId}'],
        ],
    ];

    public static array $validationRules = [
        'location_id' => 'required|int|exists:locations,id',
        'title' => 'required|string',
        'seating_model' => 'nullable|string',
        'priority' => 'nullable|int',
        'color' => 'nullable|string',
    ];

    protected $fillable = ['location_id', 'title', 'seating_model', 'priority', 'color'];

    protected $with = ['seatingRows'];

    protected $appends = ['modelClass'];

    /**
     * Liefert den singularisierten Schlüssel für API-Antworten.
     *
     * @return string Schlüsselname „seatingSection“.
     */
    public static function singularKey(): string
    {
        return 'seatingSection';
    }

    /**
     * Liefert den pluralisierten Schlüssel für API-Antworten.
     *
     * @return string Schlüsselname „seatingSections“.
     */
    public static function pluralKey(): string
    {
        return 'seatingSections';
    }

    /**
     * Bestimmt die Inertia-Komponente für den Bereich-Editor.
     *
     * @param  string  $page  Gewünschte Seite des Modell-Editors.
     * @return string Pfad der Inertia-Komponente.
     */
    public static function getVuePath(string $page)
    {
        return match ($page) {
            'editor' => 'Admin/Location/SeatingSectionEditor',
            default => parent::getVuePath($page),
        };
    }

    /**
     * Registriert die Standard-Sortierung für Sitzplatzbereiche.
     *
     * Beim Booten des Modells wird ein globaler Scope ergänzt, der Bereiche nach
     * Titel sortiert.
     *
     * @return void Der globale Sortier Scope wird beim Booten registriert.
     */
    protected static function boot()
    {
        parent::boot();
        static::addGlobalScope('order', function (Builder $builder) {
            $builder->orderBy('title', 'asc');
        });
    }

    /**
     * Liefert die Bezeichnung des Sitzplatzbereichs.
     *
     * @return string Titel des Bereichs.
     */
    public function getLabelAttribute(): string
    {
        return $this->title;
    }

    /**
     * Liefert die Klasse des für den Bereich zuständigen Sitzplatzmodells.
     *
     * Ist kein Modell hinterlegt, wird das reihenbasierte Standardmodell verwendet.
     *
     * @return string Vollqualifizierter Klassenname des Sitzplatzmodells.
     */
    public function getModelClassAttribute(): string
    {
        $modelClass = $this->attributes['seating_model'] ?? null;

        return is_string($modelClass) ? $modelClass : RowBasedSeatingModel::class;
    }

    /**
     * Liefert die Standardwerte für einen neuen Sitzplatzbereich.
     *
     * @return array<string, mixed> Standardmodell, Priorität und Farbe.
     */
    public function fillDefaults(): array
    {
        return [
            'seating_model' => RowBasedSeatingModel::class,
            'priority' => 1,
            'color' => '',
        ];
    }

    /**
     * Return the location containing this seating section.
     *
     * @return BelongsTo<Location, $this>
     */
    public function location()
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return HasMany<SeatingRow, $this>
     */
    public function seatingRows()
    {
        return $this->hasMany(SeatingRow::class);
    }

    /**
     * Setzt das Sitzplatzmodell und akzeptiert sowohl Klassennamen als auch Instanzen.
     *
     * @param  object|string  $seatingModel  Klassenname oder Instanz des Sitzplatzmodells.
     */
    public function setSeatingModelAttribute(object|string $seatingModel): void
    {
        $this->attributes['seating_model'] = is_string($seatingModel) ? $seatingModel : get_class($seatingModel);
    }
}
