<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Eindeutige Gerätenamen je Konto herstellen und Datenbankseitig sichern.
     */
    public function up(): void
    {
        /** @var array<string, int> $usedNames Bereits vergebene, normalisierte Namen je Konto. */
        $usedNames = [];

        $passkeys = DB::table('passkeys')
            ->select('id', 'user_id', 'name')
            ->orderBy('user_id')
            ->orderBy('id')
            ->get();

        foreach ($passkeys as $passkey) {
            /** @var int|string $userId */
            $userId = $passkey->user_id;
            /** @var string $name */
            $name = $passkey->name;
            $key = $this->nameKey($userId, $name);

            if (! isset($usedNames[$key])) {
                $usedNames[$key] = 1;

                continue;
            }

            $base = mb_substr($name, 0, 245);
            $suffix = 2;

            do {
                $candidate = $base.' ('.$suffix.')';
                $candidateKey = $this->nameKey($userId, $candidate);
                $suffix++;
            } while (isset($usedNames[$candidateKey]));

            DB::table('passkeys')->where('id', $passkey->id)->update(['name' => $candidate]);
            $usedNames[$candidateKey] = 1;
        }

        Schema::table('passkeys', function (Blueprint $table): void {
            $table->unique(['user_id', 'name'], 'passkeys_user_id_name_unique');
        });
    }

    /**
     * Die Eindeutigkeitsprüfung für Gerätenamen entfernen.
     */
    public function down(): void
    {
        Schema::table('passkeys', function (Blueprint $table): void {
            $table->dropUnique('passkeys_user_id_name_unique');
        });
    }

    /**
     * Vergleichsschlüssel für einen Namen innerhalb eines Kontos bilden.
     *
     * @param  int|string  $userId  Kennung des Benutzerkontos.
     * @param  string  $name  Zu normalisierender Gerätename.
     * @return string Normalisierter Schlüssel aus Konto und Namen.
     */
    private function nameKey(int|string $userId, string $name): string
    {
        return (string) $userId."\0".mb_strtolower(trim($name));
    }
};
