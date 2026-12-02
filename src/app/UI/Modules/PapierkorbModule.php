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

namespace App\UI\Modules;

use App\Http\Controllers\PapierkorbController;

/**
 * UI-Modul für den Papierkorb.
 *
 * Der Menüeintrag wird nur angezeigt, wenn der angemeldete Benutzer in
 * mindestens einer Gemeinde schreibberechtigt ist.
 */
class PapierkorbModule extends AbstractModule
{
    protected $title = 'Papierkorb';

    protected $icon = 'mdi mdi-delete-restore';

    protected $color = '#b02a37';

    protected $defaultRoute = 'admin.trash.index';

    /**
     * Prüft, ob der Papierkorb für den angemeldeten Benutzer verfügbar ist.
     *
     * @return bool true bei Schreibrechten in mindestens einer Gemeinde.
     */
    public function isActive(): bool
    {
        $user = auth()->user();

        return $user !== null && PapierkorbController::hasAdminModuleAccess($user);
    }

    /**
     * Ergänzt die Menüeinträge um den Papierkorb.
     *
     * @param  array<int|string, mixed>  $items  Bereits vorhandene Menüeinträge.
     * @return array<int|string, mixed> Erweiterte Menüeinträge.
     */
    public function addItems(array $items): array
    {
        $items[] = [
            'text' => 'Papierkorb',
            'icon' => 'mdi mdi-delete-restore',
            'url' => route('admin.trash.index'),
            'active' => request()->is('admin/papierkorb*'),
            'inertia' => true,
        ];

        return $items;
    }
}
