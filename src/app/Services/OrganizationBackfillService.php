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

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Befüllt die Organisations-Schattenmodelle idempotent aus dem Legacy-Bestand.
 */
class OrganizationBackfillService
{
    /**
     * Übernimmt Gemeinden, Pfarramtsbezirke, Hierarchien, Gemeindenutzer und Pfarramtsnutzer.
     */
    public function backfill(): void
    {
        $today = now()->toDateString();

        foreach (DB::table('cities')->orderBy('id')->get() as $city) {
            $cityId = is_scalar($city->id) ? (int) $city->id : 0;
            $organizationId = DB::table('organizations')->where('legacy_city_id', $cityId)->value('id');
            if (! is_int($organizationId) && ! is_string($organizationId)) {
                $organizationId = DB::table('organizations')->insertGetId([
                    'uuid' => (string) Str::uuid(),
                    'type' => (bool) ($city->is_org ?? false) ? 'association' : 'parish',
                    'name' => is_scalar($city->name) ? (string) $city->name : 'Gemeinde '.$cityId,
                    'legal_name' => is_scalar($city->official_name) ? (string) $city->official_name : null,
                    'valid_from' => null,
                    'valid_to' => null,
                    'legacy_city_id' => $cityId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $organizationId = (int) $organizationId;

            if (is_scalar($city->parent_id) && (int) $city->parent_id > 0) {
                $parentOrganizationId = DB::table('organizations')
                    ->where('legacy_city_id', (int) $city->parent_id)
                    ->value('id');
                if (is_int($parentOrganizationId) || is_string($parentOrganizationId)) {
                    $this->ensureRelation((int) $parentOrganizationId, $organizationId, $today);
                }
            }
        }

        foreach (DB::table('cities')->orderBy('id')->get() as $city) {
            $cityId = is_scalar($city->id) ? (int) $city->id : 0;
            $organizationId = DB::table('organizations')->where('legacy_city_id', $cityId)->value('id');
            if (! is_int($organizationId) && ! is_string($organizationId)) {
                continue;
            }
            $userIds = DB::table('city_user')->where('city_id', $cityId)->pluck('user_id');
            foreach ($userIds as $userId) {
                if (! is_scalar($userId)) {
                    continue;
                }
                $this->ensureAssignment('organization_user', 'organization_id', (int) $organizationId, (int) $userId, 'member', $today);
            }
        }

        foreach (DB::table('parishes')->orderBy('id')->get() as $parish) {
            $parishId = is_scalar($parish->id) ? (int) $parish->id : 0;
            $districtId = DB::table('districts')->where('legacy_parish_id', $parishId)->value('id');
            if (! is_int($districtId) && ! is_string($districtId)) {
                $districtId = DB::table('districts')->insertGetId([
                    'uuid' => (string) Str::uuid(),
                    'type' => 'pastoral',
                    'name' => is_scalar($parish->name) ? (string) $parish->name : 'Bezirk '.$parishId,
                    'valid_from' => null,
                    'valid_to' => null,
                    'legacy_parish_id' => $parishId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $districtId = (int) $districtId;

            if (is_scalar($parish->city_id)) {
                $organizationId = DB::table('organizations')->where('legacy_city_id', (int) $parish->city_id)->value('id');
                if (is_int($organizationId) || is_string($organizationId)) {
                    $this->ensureAssignment('district_organization', 'district_id', $districtId, (int) $organizationId, 'owner', $today, 'organization_id');
                }
            }

            foreach (DB::table('parish_user')->where('parish_id', $parishId)->pluck('user_id') as $userId) {
                if (! is_scalar($userId)) {
                    continue;
                }
                $this->ensureAssignment('district_user', 'district_id', $districtId, (int) $userId, 'member', $today);
            }
        }
    }

    /**
     * Legt eine Hierarchiebeziehung an, falls sie am Stichtag noch nicht existiert.
     */
    private function ensureRelation(int $parentId, int $childId, string $validFrom): void
    {
        $exists = DB::table('organization_relations')
            ->where('parent_organization_id', $parentId)
            ->where('child_organization_id', $childId)
            ->where('relation_type', 'member')
            ->whereDate('valid_from', $validFrom)
            ->exists();
        if ($exists) {
            return;
        }
        DB::table('organization_relations')->insert([
            'parent_organization_id' => $parentId,
            'child_organization_id' => $childId,
            'relation_type' => 'member',
            'valid_from' => $validFrom,
            'valid_to' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Legt eine datierte Zuständigkeit an, falls sie am Stichtag noch nicht existiert.
     */
    private function ensureAssignment(
        string $table,
        string $ownerColumn,
        int $ownerId,
        int $targetId,
        string $role,
        string $validFrom,
        string $targetColumn = 'user_id',
    ): void {
        $exists = DB::table($table)
            ->where($ownerColumn, $ownerId)
            ->where($targetColumn, $targetId)
            ->where('role', $role)
            ->whereDate('valid_from', $validFrom)
            ->exists();
        if ($exists) {
            return;
        }
        DB::table($table)->insert([
            $ownerColumn => $ownerId,
            $targetColumn => $targetId,
            'role' => $role,
            'valid_from' => $validFrom,
            'valid_to' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
