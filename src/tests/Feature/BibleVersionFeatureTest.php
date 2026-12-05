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

namespace Tests\Feature;

use App\Http\Middleware\ForceDomain;
use App\Models\People\User;
use App\Services\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\Fluent\AssertableJson;
use Tests\TestCase;

/**
 * Prüft die Auflösung der Standard-Bibelübersetzung aus den Benutzereinstellungen.
 */
class BibleVersionFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** @var User Angemeldete Testperson. */
    private User $user;

    /** @var string Verzeichnis mit temporären Bibeltextdateien. */
    private string $bibleDirectory;

    /**
     * Bereitet Datenbank, Bibeltexte und eine berechtigte Testperson vor.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ForceDomain::class);
        $this->user = User::factory()->create();
        $this->user->assignRole(RoleService::ROLE_SUPER_ADMIN);

        // Die echten Bibeltexte sind Betriebsdaten und in CI nicht vorhanden.
        $this->bibleDirectory = sys_get_temp_dir().'/pfarrplaner-bible-test-'.bin2hex(random_bytes(8));
        mkdir($this->bibleDirectory, 0700, true);
        file_put_contents(
            $this->bibleDirectory.'/lut17.txt',
            "Gen 1:1 Am Anfang schuf Gott Himmel und Erde.\n",
        );
        file_put_contents(
            $this->bibleDirectory.'/bb.txt',
            "Gen 1:1 Am Anfang erschuf Gott Himmel und Erde.\n",
        );
        config()->set('bible.versions', [
            'LUT17' => $this->bibleDirectory.'/lut17.txt',
            'BB' => $this->bibleDirectory.'/bb.txt',
        ]);
    }

    /**
     * Entfernt die temporären Bibeltextdateien nach dem Test.
     */
    protected function tearDown(): void
    {
        foreach (['lut17.txt', 'bb.txt'] as $filename) {
            $path = $this->bibleDirectory.'/'.$filename;
            if (file_exists($path)) {
                unlink($path);
            }
        }
        if (is_dir($this->bibleDirectory)) {
            rmdir($this->bibleDirectory);
        }
        parent::tearDown();
    }

    /**
     * Eine gespeicherte Einstellung bestimmt die Standardübersetzung.
     */
    public function test_default_bible_version_uses_user_setting(): void
    {
        $this->user->setSetting('bibleTranslation', 'BB');

        $response = $this->actingAs($this->user)->get(route('bible.text', ['reference' => '1.Mose 1,1']));

        $response->assertOk()->assertJson(
            fn (AssertableJson $json) => $json->where(
                'text',
                fn (string $text) => str_contains($text, 'Am Anfang erschuf Gott Himmel und Erde.'),
            )->etc()
        );
    }

    /**
     * Ohne gültige Einstellung gilt die erste konfigurierte Übersetzung.
     */
    public function test_default_bible_version_falls_back_to_first_configured_version(): void
    {
        $response = $this->actingAs($this->user)->get(route('bible.text', ['reference' => '1.Mose 1,1']));

        $response->assertOk()->assertJson(
            fn (AssertableJson $json) => $json->where(
                'text',
                fn (string $text) => str_contains($text, 'Am Anfang schuf Gott Himmel und Erde.'),
            )->etc()
        );
    }

    /**
     * Eine nicht mehr konfigurierte Übersetzung wird ignoriert.
     */
    public function test_invalid_user_setting_is_ignored(): void
    {
        $this->user->setSetting('bibleTranslation', 'UNKNOWN');

        $response = $this->actingAs($this->user)->get(route('bible.text', ['reference' => '1.Mose 1,1']));

        $response->assertOk()->assertJson(
            fn (AssertableJson $json) => $json->where(
                'text',
                fn (string $text) => str_contains($text, 'Am Anfang schuf Gott Himmel und Erde.'),
            )->etc()
        );
    }

    /**
     * Die Übersetzung kann über den Profile dauerhaft gespeichert werden.
     */
    public function test_profile_save_persists_bible_translation(): void
    {
        $response = $this->actingAs($this->user)->patch(route('user.profile.save'), [
            'first_name' => $this->user->first_name,
            'last_name' => $this->user->last_name,
            'email' => $this->user->email,
            'settings' => ['bibleTranslation' => 'BB'],
        ]);

        $response->assertRedirect(route('home'));
        $this->assertSame('BB', $this->user->getSetting('bibleTranslation'));
    }

    /**
     * Nicht konfigurierte Übersetzungen werden beim Speichern abgelehnt.
     */
    public function test_profile_save_rejects_unknown_bible_translation(): void
    {
        $response = $this->actingAs($this->user)->patch(route('user.profile.save'), [
            'first_name' => $this->user->first_name,
            'last_name' => $this->user->last_name,
            'email' => $this->user->email,
            'settings' => ['bibleTranslation' => 'UNKNOWN'],
        ]);

        $response->assertSessionHasErrors('settings.bibleTranslation');
    }
}
