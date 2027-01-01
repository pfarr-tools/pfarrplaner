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

namespace Tests\Unit;

use App\Contracts\Comment\CreatesComments;
use App\Contracts\Comment\DeletesComments;
use App\Events\Models\Comment\CreatedComment;
use App\Events\Models\Comment\DeletedComment;
use App\Models\Comment;
use App\Models\People\User;
use App\Models\Service;
use App\Services\RoleService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Tests\AbstractSimpleModelUnitTest;

class CommentUnitTest extends AbstractSimpleModelUnitTest
{
    protected string $modelClass = Comment::class;

    protected bool $hasPolicy = true;

    protected bool $hasFactory = true;

    public function test_comment_can_be_created_via_factory(): void
    {
        $comment = Comment::factory()->create();
        $this->assertCount(1, Comment::all());
    }

    public function test_comment_uses_registered_module_routing(): void
    {
        $this->assertContains(Model::class, class_parents(Comment::class));
        $this->assertTrue(Route::has('comment.store'));
        $this->assertTrue(Route::has('comment.destroy'));
    }

    public function test_comment_can_be_created_via_action(): void
    {
        Event::fake();

        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $service = Service::factory()->create();

        $comment = app(CreatesComments::class)->create($user, [
            'body' => 'Testkommentar',
            'private' => true,
            'commentable_type' => Service::class,
            'commentable_id' => $service->id,
        ]);

        $this->assertInstanceOf(Comment::class, $comment);
        $this->assertSame(1, Comment::count());
        $this->assertTrue((bool) $comment->private);
        Event::assertDispatched(CreatedComment::class);
    }

    public function test_comment_can_be_deleted_via_action(): void
    {
        Event::fake();

        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $comment = Comment::factory()->create(['user_id' => $user->id]);

        $result = app(DeletesComments::class)->delete($user, $comment);

        $this->assertTrue($result);
        $this->assertSame(0, Comment::count());
        Event::assertDispatched(DeletedComment::class);
    }
}
