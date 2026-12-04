<?php

namespace Tests\Feature;

use App\Models\People\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Minimaler Vertrag einer über eine Datei geladenen Migration mit Vorwärts- und Rückwärtslauf.
 */
interface PersistOfficialMigrationLifecycle
{
    public function up(): void;

    public function down(): void;
}

class PersistOfficialUserMigrationFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** Backfill account classification before legacy password flags stop being used. */
    public function test_migration_persists_official_status_and_clears_password_change_flags(): void
    {
        $migrationFiles = glob(database_path('migrations/*_persist_official_user_and_security_onboarding_state.php'));
        self::assertIsArray($migrationFiles);
        self::assertCount(1, $migrationFiles);
        /** @var PersistOfficialMigrationLifecycle $migration Einmalig auszuführende Migrationsklasse. */
        $migration = require $migrationFiles[0];

        $migration->down();
        $official = $this->createLegacyUser([
            'password' => 'legacy-hash',
            'must_change_password' => true,
        ]);
        $community = $this->createLegacyUser([
            'password' => null,
            'must_change_password' => true,
        ]);

        $migration->up();

        $official->refresh();
        $community->refresh();
        self::assertTrue($official->isOfficialUser);
        self::assertFalse($community->isOfficialUser);
        self::assertFalse((bool) $official->must_change_password);
        self::assertFalse((bool) $community->must_change_password);
    }

    /**
     * Create a user row using the schema that existed before the migration.
     *
     * @param  array<string, mixed>  $attributes  Attribute im Schema vor der Migration.
     */
    private function createLegacyUser(array $attributes): User
    {
        $legacyAttributes = User::factory()->make($attributes)->getAttributes();
        unset($legacyAttributes['is_official_user']);

        $id = DB::table('users')->insertGetId($legacyAttributes);

        return User::findOrFail($id);
    }
}
