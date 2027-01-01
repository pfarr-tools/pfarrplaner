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

namespace Tests\Feature;

use App\Contracts\Comment\CreatesComments;
use App\Models\Attachment;
use App\Models\AttachmentUploadSession;
use App\Models\Comment;
use App\Models\Leave\Absence;
use App\Models\People\User;
use App\Models\Service;
use App\Services\AttachmentUploadService;
use App\Services\RoleService;
use App\Support\MorphMap;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Prüft den kompatiblen und reversiblen Umgang mit historischen FQCN-Morph-Typen.
 */
class MorphTypeCompatibilityFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Die Morph-Map bildet alle bekannten Typen stabil und rückwärts ab.
     */
    public function test_morph_map_maps_aliases_and_historical_fqcns(): void
    {
        self::assertSame('service', (new Service)->getMorphClass());
        self::assertSame('absence', (new Absence)->getMorphClass());
        self::assertSame(Service::class, Relation::getMorphedModel('service'));
        self::assertSame('service', MorphMap::normalizeType(Service::class));
        self::assertSame('service', MorphMap::normalizeType('App\\Service'));
        self::assertSame(Service::class, MorphMap::legacyTypeFor('service'));
        self::assertSame('unknown-type', MorphMap::normalizeType('unknown-type'));
        self::assertSame('unknown-type', MorphMap::legacyTypeFor('unknown-type'));
        self::assertContains('service', MorphMap::storageValuesForClass(Service::class));
        self::assertContains(Service::class, MorphMap::storageValuesForClass(Service::class));
        self::assertContains('App\\Service', MorphMap::storageValuesForClass(Service::class));
    }

    /**
     * Die Migration schreibt FQCNs auf Aliase um und stellt sie reversibel wieder her.
     */
    public function test_morph_migration_backfills_and_reverts_stored_types(): void
    {
        $service = Service::factory()->create();
        $user = User::factory()->create();
        $now = now();
        $attachmentId = DB::table('attachments')->insertGetId([
            'title' => 'FQCN-Anhang',
            'file' => 'attachments/fqcn.pdf',
            'attachable_id' => $service->id,
            'attachable_type' => Service::class,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $legacyAttachmentId = DB::table('attachments')->insertGetId([
            'title' => 'Altklassen-Anhang',
            'file' => 'attachments/legacy.pdf',
            'attachable_id' => $service->id,
            'attachable_type' => 'App\\Service',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $commentId = DB::table('comments')->insertGetId([
            'user_id' => $user->id,
            'body' => 'FQCN-Kommentar',
            'private' => 0,
            'commentable_id' => $service->id,
            'commentable_type' => Service::class,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $sessionId = DB::table('attachment_upload_sessions')->insertGetId([
            'user_id' => $user->id,
            'attachable_type' => Service::class,
            'attachable_id' => $service->id,
            'filename' => 'offen.pdf',
            'size' => 5,
            'chunk_size' => 5,
            'total_chunks' => 1,
            'received_chunks' => '[]',
            'title' => 'Offene Sitzung',
            'expires_at' => $now->copy()->addHour(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        /** @var MorphMigrationLifecycle $migration */
        $migration = require database_path('migrations/2026_12_31_120000_migrate_legacy_morph_types.php');
        $migration->up();

        self::assertTrue($this->hasIndexName('attachments', 'legacy_morph_attachments_lookup_index'));
        self::assertTrue($this->hasIndexName('comments', 'legacy_morph_comments_lookup_index'));
        self::assertSame('service', DB::table('attachments')->where('id', $attachmentId)->value('attachable_type'));
        self::assertSame('service', DB::table('attachments')->where('id', $legacyAttachmentId)->value('attachable_type'));
        self::assertSame('service', DB::table('comments')->where('id', $commentId)->value('commentable_type'));
        self::assertSame('service', DB::table('attachment_upload_sessions')->where('id', $sessionId)->value('attachable_type'));
        self::assertSame('FQCN-Anhang', DB::table('attachments')->where('id', $attachmentId)->value('title'));
        self::assertSame(2, DB::table('attachments')->count());

        $migration->down();

        self::assertFalse($this->hasIndexName('attachments', 'legacy_morph_attachments_lookup_index'));
        self::assertFalse($this->hasIndexName('comments', 'legacy_morph_comments_lookup_index'));
        self::assertFalse($this->hasIndexColumns('attachments', ['attachable_type', 'attachable_id']));
        self::assertFalse($this->hasIndexColumns('comments', ['commentable_type', 'commentable_id']));
        $downgradedAttachment = DB::table('attachments')->where('id', $attachmentId)->value('attachable_type');
        $downgradedLegacyAttachment = DB::table('attachments')->where('id', $legacyAttachmentId)->value('attachable_type');
        $downgradedComment = DB::table('comments')->where('id', $commentId)->value('commentable_type');
        $downgradedSession = DB::table('attachment_upload_sessions')->where('id', $sessionId)->value('attachable_type');
        self::assertSame(Service::class, $downgradedAttachment);
        self::assertSame(Service::class, $downgradedLegacyAttachment);
        self::assertSame(Service::class, $downgradedComment);
        self::assertSame('App\\Models\\Service', (string) $downgradedSession);

        $migration->up();
        self::assertTrue($this->hasIndexName('attachments', 'legacy_morph_attachments_lookup_index'));
        self::assertTrue($this->hasIndexName('comments', 'legacy_morph_comments_lookup_index'));
        self::assertSame('service', DB::table('attachments')->where('id', $attachmentId)->value('attachable_type'));
        self::assertSame('service', DB::table('comments')->where('id', $commentId)->value('commentable_type'));
    }

    /**
     * Vorhandene Lookup-Indizes bleiben beim Downsizing unangetastet.
     */
    public function test_morph_migration_preserves_preexisting_lookup_indexes(): void
    {
        /** @var MorphMigrationLifecycle $migration */
        $migration = require database_path('migrations/2026_12_31_120000_migrate_legacy_morph_types.php');
        $migration->down();
        Schema::table('attachments', static function (Blueprint $table): void {
            $table->index(['attachable_type', 'attachable_id'], 'preexisting_attachments_lookup_index');
        });
        Schema::table('comments', static function (Blueprint $table): void {
            $table->index(['commentable_type', 'commentable_id'], 'preexisting_comments_lookup_index');
        });

        $migration->up();
        self::assertTrue($this->hasIndexName('attachments', 'preexisting_attachments_lookup_index'));
        self::assertFalse($this->hasIndexName('attachments', 'legacy_morph_attachments_lookup_index'));
        self::assertTrue($this->hasIndexName('comments', 'preexisting_comments_lookup_index'));
        self::assertFalse($this->hasIndexName('comments', 'legacy_morph_comments_lookup_index'));

        $migration->down();
        self::assertTrue($this->hasIndexName('attachments', 'preexisting_attachments_lookup_index'));
        self::assertTrue($this->hasIndexName('comments', 'preexisting_comments_lookup_index'));

        Schema::table('attachments', static function (Blueprint $table): void {
            $table->dropIndex('preexisting_attachments_lookup_index');
        });
        Schema::table('comments', static function (Blueprint $table): void {
            $table->dropIndex('preexisting_comments_lookup_index');
        });
        $migration->up();
        self::assertTrue($this->hasIndexName('attachments', 'legacy_morph_attachments_lookup_index'));
        self::assertTrue($this->hasIndexName('comments', 'legacy_morph_comments_lookup_index'));
    }

    /**
     * Beziehungen lesen Alias und FQCN, neue Schreibzugriffe verwenden den Alias.
     */
    public function test_relations_are_compatible_with_alias_and_fqcn_records(): void
    {
        $service = Service::factory()->create();
        $user = User::factory()->create();
        $now = now();
        $aliasAttachment = Attachment::create([
            'title' => 'Alias',
            'file' => 'attachments/alias.pdf',
            'attachable_id' => $service->id,
            'attachable_type' => 'service',
        ]);
        self::assertSame('service', $aliasAttachment->attachable_type);

        $fqcnAttachmentId = DB::table('attachments')->insertGetId([
            'title' => 'FQCN',
            'file' => 'attachments/fqcn.pdf',
            'attachable_id' => $service->id,
            'attachable_type' => Service::class,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $normalized = Attachment::create([
            'title' => 'Normalisiert',
            'file' => 'attachments/normalized.pdf',
            'attachable_id' => $service->id,
            'attachable_type' => Service::class,
        ]);
        self::assertSame('service', $normalized->attachable_type);

        $aliasComment = Comment::create([
            'user_id' => $user->id,
            'body' => 'Alias-Kommentar',
            'private' => false,
            'commentable_id' => $service->id,
            'commentable_type' => 'service',
        ]);
        self::assertSame('service', $aliasComment->commentable_type);

        $fqcnCommentId = DB::table('comments')->insertGetId([
            'user_id' => $user->id,
            'body' => 'FQCN-Kommentar',
            'private' => 0,
            'commentable_id' => $service->id,
            'commentable_type' => Service::class,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        self::assertCount(3, $service->attachments);
        self::assertCount(2, $service->comments);
        self::assertSame(1, Service::query()->whereKey($service->id)->whereHas('attachments')->count());
        self::assertSame(1, Service::query()->whereKey($service->id)->whereHas('comments')->count());
        $eagerLoaded = Service::query()->with(['attachments', 'comments'])->findOrFail($service->id);
        self::assertCount(3, $eagerLoaded->attachments);
        self::assertCount(2, $eagerLoaded->comments);
        $fqcnAttachment = Attachment::query()->findOrFail($fqcnAttachmentId);
        $fqcnComment = Comment::query()->findOrFail($fqcnCommentId);
        self::assertInstanceOf(Service::class, $fqcnAttachment->attachable);
        self::assertInstanceOf(Service::class, $fqcnComment->commentable);
        self::assertInstanceOf(Service::class, $aliasComment->commentable);

        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $created = app(CreatesComments::class)->create($user, [
            'body' => 'Alias-Aktion',
            'private' => false,
            'commentable_type' => 'service',
            'commentable_id' => $service->id,
        ]);
        self::assertSame('service', $created->commentable_type);

        $service->delete();
        $trashedAttachment = Attachment::query()->findOrFail($fqcnAttachmentId);
        self::assertInstanceOf(Service::class, $trashedAttachment->resolveAttachableIncludingTrashed());
    }

    /**
     * Upload-Sitzungen akzeptieren Alias und FQCN und speichern kanonische Aliase.
     */
    public function test_upload_sessions_resolve_alias_and_historical_fqcn(): void
    {
        Storage::fake();
        config(['attachments.upload.chunk_size' => 10]);
        $user = User::factory()->createOne();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $service = Service::factory()->createOne();
        $uploads = app(AttachmentUploadService::class);
        $payload = [
            'target_id' => $service->id,
            'filename' => 'photo.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 10,
            'total_chunks' => 1,
            'title' => 'Upload',
        ];

        $fromFqcn = $uploads->start($user, array_merge($payload, ['target_type' => Service::class]));
        self::assertSame('service', $fromFqcn->attachable_type);
        $fromAlias = $uploads->start($user, array_merge($payload, ['target_type' => 'service']));
        self::assertSame('service', $fromAlias->attachable_type);

        $legacyId = DB::table('attachment_upload_sessions')->insertGetId([
            'user_id' => $user->id,
            'attachable_type' => Service::class,
            'attachable_id' => $service->id,
            'filename' => 'legacy.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 10,
            'chunk_size' => 10,
            'total_chunks' => 1,
            'received_chunks' => '[]',
            'title' => 'Alt-Upload',
            'expires_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $legacySession = AttachmentUploadSession::query()->findOrFail($legacyId);
        self::assertSame($legacyId, $uploads->status($user, $legacySession)->id);
    }

    /**
     * Prüft einen Index mit exakt diesem Namen.
     *
     * @param  string  $table  Tabellenname.
     * @param  string  $indexName  Indexname.
     */
    private function hasIndexName(string $table, string $indexName): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['name'] ?? null) === $indexName) {
                return true;
            }
        }

        return false;
    }

    /**
     * Prüft einen Index mit exakt diesen Spalten.
     *
     * @param  string  $table  Tabellenname.
     * @param  list<string>  $columns  Indexspalten.
     */
    private function hasIndexColumns(string $table, array $columns): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['columns'] ?? []) === $columns) {
                return true;
            }
        }

        return false;
    }
}

/**
 * Minimaler Vertrag einer geladenen Morph-Typ-Migration.
 */
interface MorphMigrationLifecycle
{
    public function up(): void;

    public function down(): void;
}
