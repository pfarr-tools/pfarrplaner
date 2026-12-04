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

use App\Models\People\User;
use Illuminate\Support\Facades\Hash;

// Legt ausschließlich in der isolierten Performance-Testinstanz ein Demokonto an.
$email = getenv('PERFORMANCE_TEST_EMAIL') ?: 'performance@example.test';
$user = User::query()->where('email', $email)->first();
if ($user === null) {
    $user = User::factory()->create(['email' => $email]);
}
$user->forceFill([
    'is_official_user' => true,
    'is_locked' => false,
    'password' => Hash::make('isolated-performance-test-only'),
    'email_verified_at' => now(),
    'security_onboarding_email_logins' => 0,
])->save();
