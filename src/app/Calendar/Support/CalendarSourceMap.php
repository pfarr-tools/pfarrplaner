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

namespace App\Calendar\Support;

use App\Models\Calendar\Day;
use App\Models\Leave\Absence;
use App\Models\Rites\Baptism;
use App\Models\Rites\Funeral;
use App\Models\Rites\Wedding;
use App\Models\Service;
use InvalidArgumentException;

/**
 * Stabile Quellaliasse für Kalendereinträge.
 *
 * Die Aliase werden im Read Model gespeichert, damit Quellen nicht von
 * PHP-Klassennamen abhängen. Die bestehende polymorphe Zuordnung von
 * Anhängen und Kommentaren bleibt unverändert; deshalb wird keine globale
 * Laravel-Morph-Map erzwungen.
 */
final class CalendarSourceMap
{
    /** @var array<string, class-string> */
    private const ALIASES = [
        'service' => Service::class,
        'absence' => Absence::class,
        'baptism' => Baptism::class,
        'funeral' => Funeral::class,
        'wedding' => Wedding::class,
        'day' => Day::class,
    ];

    /**
     * Liefert den stabilen Alias für eine Modellklasse.
     *
     * @param  class-string  $modelClass  Quellmodell.
     */
    public static function aliasFor(string $modelClass): string
    {
        $alias = array_search($modelClass, self::ALIASES, true);
        if (! is_string($alias)) {
            throw new InvalidArgumentException('Unbekannte Kalenderquelle: '.$modelClass);
        }

        return $alias;
    }

    /**
     * Liefert die Modellklasse zu einem Alias.
     *
     * @return class-string
     */
    public static function modelFor(string $alias): string
    {
        if (! isset(self::ALIASES[$alias])) {
            throw new InvalidArgumentException('Unbekannter Kalenderquellen-Alias: '.$alias);
        }

        return self::ALIASES[$alias];
    }

    /**
     * Prüft, ob ein Alias registriert ist.
     */
    public static function has(string $alias): bool
    {
        return isset(self::ALIASES[$alias]);
    }
}
