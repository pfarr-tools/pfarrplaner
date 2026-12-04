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
use Illuminate\Support\Str;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Erzeugt das vollständige Skelett für ein neues Modell.
 *
 * Der Befehl ruft die einzelnen Generatoren für Contracts, Events und
 * Actions auf und legt damit neun miteinander verbundene Klassen an.
 */
#[AsCommand(name: 'make:skeleton')]
class SkeletonMakeCommand extends AbstractSkeletonBuilder
{
    use CreatesMatchingTest;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $name = 'make:skeleton';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a new create contract skeleton';

    protected $type = 'Contract';

    protected $verb = 'creates';

    /**
     * Get the stub file for the generator.
     *
     * @return string
     */
    protected function getStub()
    {
        return $this->resolveStubPath('/stubs/contracts.create.stub');
    }

    /**
     * Erzeugt die Contracts, Events und Actions für den angegebenen Namen.
     *
     * Aus dem Eingabenamen werden Singular- und Pluralformen abgeleitet und die
     * Einzelgeneratoren der Reihe nach aufgerufen.
     *
     * @return null Es wird kein eigener Status zurückgegeben.
     */
    public function handle()
    {
        $basename = Str::studly($this->getNameInput());
        $plural = Str::plural($basename);

        // create contracts
        $this->call('make:create-contract', ['name' => 'Creates'.$plural]);
        $this->call('make:update-contract', ['name' => 'Updates'.$plural]);
        $this->call('make:delete-contract', ['name' => 'Deletes'.$plural]);

        // create events
        $this->call('make:create-event', ['name' => 'Created'.$basename]);
        $this->call('make:update-event', ['name' => 'Updated'.$basename]);
        $this->call('make:delete-event', ['name' => 'Deleted'.$basename]);

        // create actions
        $this->call('make:create-action', ['name' => 'Create'.$basename]);
        $this->call('make:update-action', ['name' => 'Update'.$basename]);
        $this->call('make:delete-action', ['name' => 'Delete'.$basename]);

        return null;
    }
}
