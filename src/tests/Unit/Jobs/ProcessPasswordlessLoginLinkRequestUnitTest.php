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

namespace Tests\Unit\Jobs;

use App\Jobs\ProcessPasswordlessLoginLinkRequest;
use App\Mail\User\LoginLink;
use App\Models\People\User;
use Illuminate\Mail\PendingMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Mockery\Expectation;
use Mockery\MockInterface;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

/** Prüft Wiederholung, Fehlerpfad und Idempotenz des Anmeldelink-Jobs. */
final class ProcessPasswordlessLoginLinkRequestUnitTest extends TestCase
{
    /** Der Job muss eine begrenzte Wiederholung mit gestaffeltem Backoff deklarieren. */
    public function test_job_declares_limited_retries_and_backoff(): void
    {
        $job = new ProcessPasswordlessLoginLinkRequest('person@example.test');

        $tries = (new ReflectionMethod($job, 'tries'))->invoke($job);
        self::assertIsInt($tries);
        self::assertSame(3, $tries);

        $backoff = (new ReflectionMethod($job, 'backoff'))->invoke($job);
        self::assertSame([1, 5, 15], $backoff);
    }

    /** Ein Mailfehler darf keinen unbrauchbaren Anmeldelink zurücklassen. */
    public function test_mail_failure_removes_the_created_login_link(): void
    {
        $user = User::factory()->create(['email' => 'person@example.test']);
        /** @var PendingMail&MockInterface $pendingMail */
        $pendingMail = Mockery::mock(PendingMail::class);
        /** @var Expectation $expectation Erwartung an den fehlgeschlagenen Mailversand. */
        $expectation = $pendingMail->shouldReceive('queue');
        $expectation->once()
            ->andThrow(new RuntimeException('Mailversand fehlgeschlagen'));
        Mail::shouldReceive('to')->once()->with($user->email)->andReturn($pendingMail);

        (new ProcessPasswordlessLoginLinkRequest('PERSON@example.test'))->handle();

        self::assertSame(0, DB::table('passwordless_login_links')->count());
    }

    /**
     * Nach einem Mailfehler erzeugt der erneute Lauf genau einen brauchbaren Link.
     *
     * Der fehlgeschlagene erste Versand wird in test_mail_failure_removes_the_created_login_link
     * geprüft und hinterlässt keine Linkzeile. Dieser Test prüft den anschließenden Lauf mit einem
     * eigenen Mail::fake(), ohne den Mockery-Mock des Fassaden-Roots zu überschreiben.
     */
    public function test_retry_after_mail_failure_creates_exactly_one_usable_link(): void
    {
        $user = User::factory()->create(['email' => 'person@example.test']);
        Mail::fake();

        self::assertSame(0, DB::table('passwordless_login_links')->count());

        (new ProcessPasswordlessLoginLinkRequest((string) $user->email))->handle();

        self::assertSame(1, DB::table('passwordless_login_links')->whereNull('consumed_at')->count());
        Mail::assertQueued(LoginLink::class, 1);
    }

    /** Ein zweiter Lauf darf keinen zweiten gleichzeitig gültigen Link hinterlassen. */
    public function test_rerunning_supersedes_the_previous_unconsumed_link(): void
    {
        $user = User::factory()->create(['email' => 'person@example.test']);
        Mail::fake();

        (new ProcessPasswordlessLoginLinkRequest((string) $user->email))->handle();
        /** @var object{id: int} $firstLink */
        $firstLink = DB::table('passwordless_login_links')->firstOrFail();
        (new ProcessPasswordlessLoginLinkRequest((string) $user->email))->handle();

        self::assertSame(2, DB::table('passwordless_login_links')->count());
        self::assertSame(1, DB::table('passwordless_login_links')->whereNull('consumed_at')->count());
        self::assertNotNull(DB::table('passwordless_login_links')->where('id', $firstLink->id)->value('consumed_at'));
        Mail::assertQueued(LoginLink::class, 2);
    }
}
