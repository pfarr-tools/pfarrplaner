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

namespace App\UI\Modules;

/**
 * Basisklasse für konfigurierbare UI-Module.
 *
 * Hält Titel, Icon, Farbe, Standardroute und Konfiguration des Moduls.
 * Konkrete Module ergänzen über addItems() ihre Einträge im Seitenmenü;
 * isActive() entscheidet anhand der gespeicherten Konfiguration über die
 * Sichtbarkeit.
 */
class AbstractModule
{
    /** @var string */
    protected $title = '';

    /** @var string */
    protected $icon = 'puzzle';

    /** @var string */
    protected $color = 'black';

    /** @var array<string, mixed> */
    protected $config = [];

    /** @var string */
    protected $defaultRoute = '';

    /**
     * @param  array<string, mixed>  $config  Module configuration values.
     */
    public function __construct(array $config)
    {
        $this->config = $config;
    }

    /**
     * Prüft, ob das Modul in der Konfiguration aktiviert ist.
     *
     * @return bool true, wenn der Konfigurationsschlüssel des Moduls gesetzt ist.
     */
    public function isActive(): bool
    {
        return (bool) ($this->config[$this->getKey()] ?? false);
    }

    /**
     * Ergänzt die Menüeinträge um die Einträge dieses Moduls.
     *
     * Die Basisklasse lässt die übergebenen Einträge unverändert; konkrete
     * Module hängen ihre eigenen Einträge an.
     *
     * @param  array<int|string, mixed>  $items  Bereits vorhandene Menüeinträge.
     * @return array<int|string, mixed> Erweiterte Menüeinträge.
     */
    public function addItems(array $items): array
    {
        return $items;
    }

    /**
     * Liefert den Anzeigetitel des Moduls.
     *
     * @return string Angezeigter Titel.
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * Setzt den Anzeigetitel des Moduls.
     *
     * @param  string  $title  Neuer Titel.
     */
    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    /**
     * Liefert die Icon-Klasse des Moduls.
     *
     * @return string Icon-Bezeichnung.
     */
    public function getIcon(): string
    {
        return $this->icon;
    }

    /**
     * Setzt die Icon-Klasse des Moduls.
     *
     * @param  string  $icon  Neue Icon-Bezeichnung.
     */
    public function setIcon(string $icon): void
    {
        $this->icon = $icon;
    }

    /**
     * Liefert die Kennfarbe des Moduls.
     *
     * @return string Farbwert.
     */
    public function getColor(): string
    {
        return $this->color;
    }

    /**
     * Setzt die Kennfarbe des Moduls.
     *
     * @param  string  $color  Neuer Farbwert.
     */
    public function setColor(string $color): void
    {
        $this->color = $color;
    }

    /**
     * Liefert den Konfigurationsschlüssel des Moduls.
     *
     * Der Schlüssel wird aus dem aufgerufenen Klassennamen abgeleitet, indem
     * der Namespace-Teil und das Suffix Module entfernt werden.
     *
     * @return string Schlüssel in Kleinbuchstaben.
     */
    public function getKey(): string
    {
        return strtolower(str_replace('App\\UI\\s\\', '', str_replace('Module', '', get_called_class())));
    }

    /** @return array<string, mixed> */
    public function getConfig(): array
    {
        return $this->config;
    }

    /** @param  array<string, mixed>  $config  Module configuration values. */
    public function setConfig(array $config): void
    {
        $this->config = $config;
    }

    /**
     * Liefert die Standardroute des Moduls.
     *
     * @return string Routenname, auf den das Modul verweist.
     */
    public function getDefaultRoute(): string
    {
        return $this->defaultRoute;
    }

    /**
     * Setzt die Standardroute des Moduls.
     *
     * @param  string  $defaultRoute  Neuer Routenname.
     */
    public function setDefaultRoute(string $defaultRoute): void
    {
        $this->defaultRoute = $defaultRoute;
    }
}
