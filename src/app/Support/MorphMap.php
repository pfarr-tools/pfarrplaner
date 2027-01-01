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

namespace App\Support;

use App\Models\Leave\Absence;
use App\Models\Rites\Baptism;
use App\Models\Rites\Funeral;
use App\Models\Rites\Wedding;
use App\Models\Service;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Stabile Morph-Aliasse für die historisch mit FQCN gespeicherten Zuordnungen.
 *
 * Die Aliase werden in Laravel registriert, ohne eine erzwungene Morph-Map zu
 * aktivieren. Dadurch bleiben bestehende FQCN-Datensätze lesbar, während neue
 * Zuordnungen kanonisch als Alias gespeichert werden. Die Migrationen nutzen
 * dieselben Zuordnungen für den Vorwärts-Backfill und die Rücknahme.
 */
final class MorphMap
{
    /** @var array<string, class-string<Model>> */
    private const ALIASES = [
        'service' => Service::class,
        'absence' => Absence::class,
        'baptism' => Baptism::class,
        'funeral' => Funeral::class,
        'wedding' => Wedding::class,
    ];

    /**
     * Historische Klassennamen vor der Umstellung auf das Namespace-Schema.
     *
     * @var array<string, string>
     */
    private const LEGACY_CLASS_NAMES = [
        'App\\Service' => 'service',
        'App\\Absence' => 'absence',
        'App\\Baptism' => 'baptism',
        'App\\Funeral' => 'funeral',
        'App\\Wedding' => 'wedding',
    ];

    /**
     * Registriert die stabilen Aliasse bei Laravel.
     */
    public static function register(): void
    {
        Relation::morphMap(self::aliases());
    }

    /**
     * Liefert die vollständige Zuordnung von Alias zu Modellklasse.
     *
     * @return array<string, class-string<Model>>
     */
    public static function aliases(): array
    {
        return self::ALIASES;
    }

    /**
     * Normalisiert einen gespeicherten oder übergebenen Morph-Typ auf seinen Alias.
     *
     * Bekannte FQCNs und historische Kurznamen werden auf den stabilen Alias
     * abgebildet. Unbekannte Werte bleiben unverändert, damit keine vorhandenen
     * Zuordnungen stillschweigend umgeschrieben werden.
     *
     * @param  string|null  $type  Alias, FQCN oder historischer Klassenname.
     * @return string|null Kanonischer Alias oder unveränderter Ausgangswert.
     */
    public static function normalizeType(?string $type): ?string
    {
        if ($type === null || $type === '') {
            return $type;
        }
        if (isset(self::ALIASES[$type])) {
            return $type;
        }

        $alias = array_search($type, self::ALIASES, true);
        if (is_string($alias)) {
            return $alias;
        }

        return self::LEGACY_CLASS_NAMES[$type] ?? $type;
    }

    /**
     * Liefert den zugehörigen historischen FQCN für einen Morph-Typ.
     *
     * @param  string  $type  Alias, FQCN oder historischer Klassenname.
     * @return string Modell-FQCN oder unveränderter Ausgangswert.
     */
    public static function legacyTypeFor(string $type): string
    {
        $normalized = self::normalizeType($type);
        if ($normalized !== null && isset(self::ALIASES[$normalized])) {
            return self::ALIASES[$normalized];
        }

        return $type;
    }

    /**
     * Ermittelt die Modellklasse zu einem gespeicherten Morph-Typ.
     *
     * @param  string|null  $type  Alias, FQCN oder historischer Klassenname.
     * @return class-string<Model>|null Modellklasse oder null für unbekannte Typen.
     */
    public static function modelClass(?string $type): ?string
    {
        if ($type === null || $type === '') {
            return null;
        }
        if (isset(self::ALIASES[$type])) {
            return self::ALIASES[$type];
        }

        $alias = array_search($type, self::ALIASES, true);
        if (is_string($alias)) {
            return self::ALIASES[$alias];
        }

        $legacyAlias = self::LEGACY_CLASS_NAMES[$type] ?? null;
        if ($legacyAlias !== null) {
            return self::ALIASES[$legacyAlias];
        }

        return null;
    }

    /**
     * Liefert einen stabilen Alias für eine bekannte Modellklasse.
     *
     * @param  string  $class  Modellklasse.
     * @return string|null Alias oder null für nicht gemappte Klassen.
     */
    public static function aliasForClass(string $class): ?string
    {
        $alias = array_search($class, self::ALIASES, true);

        return is_string($alias) ? $alias : null;
    }

    /**
     * Liefert alle kompatiblen Speicherwerte einer Modellklasse.
     *
     * Die Liste enthält den kanonischen Alias, den aktuellen FQCN und frühere
     * Kurznamen. Sie wird für rückwärtskompatible polymorphe Abfragen genutzt.
     *
     * @param  string  $class  Modellklasse.
     * @return list<string> Akzeptierte gespeicherte Morph-Typen.
     */
    public static function storageValuesForClass(string $class): array
    {
        $values = [$class];
        $alias = self::aliasForClass($class);
        if ($alias !== null) {
            $values[] = $alias;
            foreach (self::LEGACY_CLASS_NAMES as $legacyClass => $legacyAlias) {
                if ($legacyAlias === $alias) {
                    $values[] = $legacyClass;
                }
            }
        }

        return array_values(array_unique($values));
    }
}
