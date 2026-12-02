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

namespace App\Console\Commands\Skeleton;

use Illuminate\Console\Concerns\CreatesMatchingTest;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Erzeugt aus einer Vorlage ein Ereignis für einen abgeschlossenen Änderungs-Vorgang.
 *
 * Der Generatorbefehl make:update-event legt die Klasse unter Models ab und
 * erzeugt zusätzlich einen passenden Test.
 */
#[AsCommand(name: 'make:update-event')]
class SkeletonUpdateEventCommand extends AbstractSkeletonBuilder
{
    use CreatesMatchingTest;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $name = 'make:update-event';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a new update event skeleton';

    protected $type = 'Event';

    protected $verb = 'updated';

    protected $namespaceAdditions = ['Models'];
}
