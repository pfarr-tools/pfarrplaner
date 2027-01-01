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

use App\Models\Ads\AdConfig;
use App\Models\Attachment;
use App\Models\Calendar\Occurence;
use App\Models\Comment;
use App\Models\Leave\Absence;
use App\Models\Leave\Replacement;
use App\Models\People\User;
use App\Models\Rites\Baptism;
use App\Models\Rites\Funeral;
use App\Models\Rites\Wedding;
use App\Models\Service;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SoftDeleteFeatureTest extends TestCase
{
    /**
     * @return void
     */
    public function test_service_soft_delete_cascades_to_rites_and_ad_configs_and_restore_rebuilds_occurrences()
    {
        Storage::fake();

        $user = User::factory()->create();
        $service = Service::factory()->create();
        $baptism = Baptism::factory()->create(['service_id' => $service->id, 'city_id' => $service->city_id]);
        $funeral = Funeral::factory()->create(['service_id' => $service->id]);
        $wedding = Wedding::factory()->create(['service_id' => $service->id]);
        $adConfig = AdConfig::factory()->create(['service_id' => $service->id]);
        $attachmentPath = 'attachments/service-soft-delete-test.pdf';
        Storage::put($attachmentPath, 'attachment');
        $attachment = Attachment::create([
            'title' => 'Ablauf',
            'file' => $attachmentPath,
            'attachable_id' => $service->id,
            'attachable_type' => Service::class,
        ]);

        $serviceDate = $service->date;
        self::assertNotNull($serviceDate);
        Occurence::create([
            'service_id' => $service->id,
            'recurrence_key' => 'manual-test',
            'start' => $serviceDate,
            'end' => $serviceDate->copy()->addHour(),
        ]);

        $this->actingAs($user);
        $service->delete();

        $this->assertSoftDeleted($service);
        $this->assertSoftDeleted($baptism);
        $this->assertSoftDeleted($funeral);
        $this->assertSoftDeleted($wedding);
        $this->assertSoftDeleted($adConfig);
        $this->assertDatabaseHas('services', ['id' => $service->id, 'deleted_by' => $user->id]);
        $this->assertDatabaseHas('baptisms', ['id' => $baptism->id, 'deleted_by' => $user->id]);
        $this->assertDatabaseHas('funerals', ['id' => $funeral->id, 'deleted_by' => $user->id]);
        $this->assertDatabaseHas('weddings', ['id' => $wedding->id, 'deleted_by' => $user->id]);
        $this->assertDatabaseHas('ad_configs', ['id' => $adConfig->id, 'deleted_by' => $user->id]);
        $this->assertDatabaseHas('attachments', ['id' => $attachment->id, 'attachable_id' => $service->id]);
        Storage::assertExists($attachmentPath);
        $this->assertDatabaseMissing('occurences', ['service_id' => $service->id]);

        $service->restore();

        $this->assertDatabaseHas('services', ['id' => $service->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('baptisms', ['id' => $baptism->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('funerals', ['id' => $funeral->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('weddings', ['id' => $wedding->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('ad_configs', ['id' => $adConfig->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('services', ['id' => $service->id, 'deleted_by' => null]);
        $this->assertDatabaseHas('baptisms', ['id' => $baptism->id, 'deleted_by' => null]);
        $this->assertDatabaseHas('funerals', ['id' => $funeral->id, 'deleted_by' => null]);
        $this->assertDatabaseHas('weddings', ['id' => $wedding->id, 'deleted_by' => null]);
        $this->assertDatabaseHas('ad_configs', ['id' => $adConfig->id, 'deleted_by' => null]);
        $this->assertDatabaseHas('attachments', ['id' => $attachment->id, 'attachable_id' => $service->id]);
        Storage::assertExists($attachmentPath);
        $this->assertGreaterThan(0, Occurence::where('service_id', $service->id)->count());
    }

    /**
     * @return void
     */
    public function test_absence_soft_delete_cascades_to_replacement_and_restore_keeps_assigned_users()
    {
        $actingUser = User::factory()->create();
        $absence = Absence::factory()->create();
        $replacement = Replacement::factory()->create(['absence_id' => $absence->id]);
        $user = User::factory()->create();
        $replacement->users()->attach($user->id);

        $this->actingAs($actingUser);
        $absence->delete();

        $this->assertSoftDeleted($absence);
        $this->assertSoftDeleted($replacement);
        $this->assertDatabaseHas('absences', ['id' => $absence->id, 'deleted_by' => $actingUser->id]);
        $this->assertDatabaseHas('replacements', ['id' => $replacement->id, 'deleted_by' => $actingUser->id]);
        $this->assertDatabaseHas('replacement_user', [
            'replacement_id' => $replacement->id,
            'user_id' => $user->id,
        ]);

        $absence->restore();

        $this->assertDatabaseHas('absences', ['id' => $absence->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('replacements', ['id' => $replacement->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('absences', ['id' => $absence->id, 'deleted_by' => null]);
        $this->assertDatabaseHas('replacements', ['id' => $replacement->id, 'deleted_by' => null]);
        $this->assertSame(
            1,
            Replacement::query()->findOrFail($replacement->id)->users()->count()
        );
    }

    /**
     * @return void
     */
    public function test_service_force_delete_removes_attachments_and_stored_files()
    {
        Storage::fake();

        $service = Service::factory()->create();
        $attachmentPath = 'attachments/service-force-delete-test.pdf';
        Storage::put($attachmentPath, 'attachment');
        $attachment = Attachment::create([
            'title' => 'Ablauf',
            'file' => $attachmentPath,
            'attachable_id' => $service->id,
            'attachable_type' => Service::class,
        ]);

        $service->delete();
        $service->forceDelete();

        $this->assertDatabaseMissing('attachments', ['id' => $attachment->id]);
        Storage::assertMissing($attachmentPath);
    }

    /**
     * Force-Delete entfernt polymorphe Kommentare, Soft-Delete erhält sie.
     */
    public function test_force_delete_removes_comments_for_service_and_rites_while_soft_delete_keeps_them(): void
    {
        $user = User::factory()->create();
        $models = [
            Service::factory()->create(),
            Baptism::factory()->create(),
            Funeral::factory()->create(),
            Wedding::factory()->create(),
        ];
        $commentIds = [];

        foreach ($models as $model) {
            $aliasComment = Comment::create([
                'user_id' => $user->id,
                'body' => 'Alias-Kommentar',
                'private' => false,
                'commentable_id' => $model->id,
                'commentable_type' => $model->getMorphClass(),
            ]);
            $fqcnCommentId = DB::table('comments')->insertGetId([
                'user_id' => $user->id,
                'body' => 'FQCN-Kommentar',
                'private' => 0,
                'commentable_id' => $model->id,
                'commentable_type' => $model::class,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $commentIds[$model::class] = [$aliasComment->id, $fqcnCommentId];
            self::assertSame(2, $model->comments()->count());
        }

        $service = $models[0];
        $service->delete();
        self::assertSame(2, $service->comments()->count());
        self::assertSame(2, DB::table('comments')->whereIn('id', $commentIds[Service::class])->count());
        $service->restore();
        self::assertSame(2, $service->comments()->count());

        foreach ($models as $model) {
            $model->forceDelete();
            self::assertSame(
                0,
                DB::table('comments')->whereIn('id', $commentIds[$model::class])->count(),
                'Kommentare blieben nach Force-Delete erhalten: '.$model::class
            );
        }
    }
}
