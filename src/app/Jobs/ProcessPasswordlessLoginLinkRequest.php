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

namespace App\Jobs;

use App\Mail\User\LoginLink;
use App\Models\People\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Process an email-link request after its generic HTTP response is sent. */
class ProcessPasswordlessLoginLinkRequest implements ShouldQueue
{
    use Dispatchable;

    /** Create a deferred passwordless login-link request for the supplied email. */
    public function __construct(private readonly string $email) {}

    /**
     * Limit retries so a failing mail transport cannot generate links indefinitely.
     *
     * @return int Maximum number of attempts for this job.
     */
    public function tries(): int
    {
        return 3;
    }

    /**
     * Wait progressively longer between retries of a failing mail transport.
     *
     * @return list<int> Delay in seconds before each retry.
     */
    public function backoff(): array
    {
        return [1, 5, 15];
    }

    /** Create and queue a one-time nonce only when the address belongs to an account. */
    public function handle(): void
    {
        $user = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($this->email)])
            ->where('is_official_user', true)
            ->where('is_locked', false)
            ->first();
        if ($user === null) {
            return;
        }

        // Keep the nonce out of both database rows and serialized mail payloads.
        $nonce = bin2hex(random_bytes(32));
        $now = now();
        $expiresAt = $now->copy()->addMinutes(10);
        $linkId = DB::transaction(function () use ($user, $nonce, $now, $expiresAt): ?int {
            $lockedUser = User::query()->lockForUpdate()->whereKey($user->getKey())->first();
            if ($lockedUser === null) {
                return null;
            }
            if (! $lockedUser->isOfficialUser || $lockedUser->isLocked) {
                return null;
            }
            DB::table('passwordless_login_links')
                ->where('user_id', $lockedUser->getKey())
                ->whereNull('consumed_at')
                ->update(['consumed_at' => $now, 'updated_at' => $now]);

            return (int) DB::table('passwordless_login_links')->insertGetId([
                'user_id' => $lockedUser->getKey(),
                'token_hash' => hash('sha256', $nonce),
                'expires_at' => $expiresAt,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        if ($linkId === null) {
            return;
        }

        try {
            Mail::to($user->email)->queue(new LoginLink($nonce));
        } catch (\Throwable) {
            DB::table('passwordless_login_links')->where('id', $linkId)->delete();
        }
    }
}
