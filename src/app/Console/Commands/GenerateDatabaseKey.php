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

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Encryption\Encrypter;

/**
 * Erzeugt den Schlüssel für die Verschlüsselung von Datenbankfeldern.
 *
 * Der Schlüssel wird mit --show nur angezeigt oder sonst in die
 * Umgebungsdatei geschrieben und in die laufende Konfiguration übernommen.
 * Bestehende Schlüssel werden nur nach ausdrücklicher Bestätigung ersetzt.
 */
class GenerateDatabaseKey extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'key:database
                    {--show : Display the key instead of modifying files}
                    {--force : Force the operation to run when in production}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Set the key for database encryption';

    /**
     * Execute the console command.
     *
     * @return void
     */
    public function handle()
    {
        $key = $this->generateRandomKey();

        if ($this->option('show')) {
            $this->line('<comment>'.$key.'</comment>');

            return;
        }

        // Next, we will replace the application key in the environment file so it is
        // automatically setup for this developer. This key gets generated using a
        // secure random byte generator and is later base64 encoded for storage.
        if (! $this->setKeyInEnvironmentFile($key)) {
            return;
        }

        config()->set('database.key', $key);

        $this->info('Database encryption key set successfully.');
    }

    /**
     * Generate a random key for the application.
     *
     * @return string
     */
    protected function generateRandomKey()
    {
        /** @var string $cipher Konfiguriertes Verschlüsselungsverfahren. */
        $cipher = config('database.cipher');

        return 'base64:'.base64_encode(Encrypter::generateKey($cipher));
    }

    /**
     * Set the application key in the environment file.
     *
     * @param  string  $key
     * @return bool
     */
    protected function setKeyInEnvironmentFile($key)
    {
        /** @var string $currentKey Aktuell konfigurierter Datenbankschlüssel. */
        $currentKey = config('database.key');

        if (strlen($currentKey) !== 0 && (! $this->confirmToProceed())) {
            return false;
        }

        $this->writeNewEnvironmentFileWith($key);

        return true;
    }

    /**
     * Check whether the environment file already contains a database key entry.
     */
    protected function environmentFileWithExists(): int|false
    {
        $contents = file_get_contents($this->laravel->environmentFilePath());
        if ($contents === false) {
            return false;
        }

        return preg_match($this->keyReplacementPattern(), $contents);
    }

    /**
     * Write a new environment file with the given key.
     *
     * @param  string  $key
     * @return void
     */
    protected function writeNewEnvironmentFileWith($key)
    {
        $environmentFilePath = $this->laravel->environmentFilePath();
        $rawContents = file_get_contents($environmentFilePath);
        $contents = is_string($rawContents) ? $rawContents : '';

        if ($this->environmentFileWithExists() !== false) {
            file_put_contents($environmentFilePath, preg_replace(
                $this->keyReplacementPattern(),
                'DATABASE_KEY='.$key,
                $contents
            ));

            return;
        }
        file_put_contents($environmentFilePath,
            $contents.PHP_EOL.
            '# You should backup this key in a safe secure place'.PHP_EOL.
            'DATABASE_KEY='.$key.PHP_EOL
        );
    }

    /**
     * Get a regex pattern that will match env APP_KEY with any random key.
     *
     * @return string
     */
    protected function keyReplacementPattern()
    {
        /** @var string $currentKey Aktuell konfigurierter Datenbankschlüssel. */
        $currentKey = config('database.key');
        $escaped = preg_quote('='.$currentKey, '/');

        return "/^DATABASE_KEY{$escaped}/m";
    }
}
