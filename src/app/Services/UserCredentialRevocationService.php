<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <christoph@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace App\Services;

use App\Models\OAuthAccessToken;
use App\Models\OAuthAuthorizationCode;
use App\Models\OAuthClient;
use App\Models\OAuthRefreshToken;
use App\Models\People\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Widerruft alle Zugangsdaten eines Benutzers über persönliche, OAuth- und Downloadpfade hinweg.
 */
final class UserCredentialRevocationService
{
    /**
     * Erzeugt den Dienst mit Download-Grant-Widerruf.
     */
    public function __construct(private readonly DocumentDownloadService $downloads) {}

    /**
     * Widerruft persönliche Tokens, OAuth-Tokens/Codes, Download-Grants und deaktiviert persönliche Clients.
     */
    public function revokeAllForUser(
        User $user,
        bool $deactivatePersonalClients = true,
        bool $clearLegacyToken = true,
    ): void {
        $userId = $user->getKey();
        if (! is_int($userId) && ! is_string($userId)) {
            return;
        }

        $personalTokenIds = [];
        foreach ($user->tokens()->pluck('id') as $tokenId) {
            if (is_int($tokenId) || is_string($tokenId)) {
                $personalTokenIds[] = $tokenId;
            }
        }
        $user->tokens()->delete();
        foreach ($personalTokenIds as $tokenId) {
            $this->downloads->revokeForPersonalToken($tokenId);
        }

        $personalClientIds = [];
        if ($deactivatePersonalClients) {
            $clients = OAuthClient::query()
                ->where('created_by_user_id', $userId)
                ->whereNull('organization_id')
                ->get();
            foreach ($clients as $client) {
                $clientId = $client->getKey();
                if (is_int($clientId) || is_string($clientId)) {
                    $personalClientIds[] = $clientId;
                }
                if ($client->active || $client->revoked_at === null) {
                    $client->forceFill([
                        'active' => false,
                        'revoked_at' => $client->revoked_at ?? now(),
                    ])->save();
                }
            }
        }

        $accessIds = [];
        foreach (OAuthAccessToken::query()
            ->where(function (Builder $query) use ($userId, $personalClientIds): void {
                $query->where('user_id', $userId);
                if ($personalClientIds !== []) {
                    $query->orWhereIn('oauth_client_id', $personalClientIds);
                }
            })
            ->pluck('id') as $accessId) {
            if (is_int($accessId) || is_string($accessId)) {
                $accessIds[] = $accessId;
            }
        }
        if ($accessIds !== []) {
            $this->downloads->revokeForOAuthAccessTokenIds($accessIds);
        }
        $this->downloads->revokeForUser($userId);
        foreach ($personalClientIds as $clientId) {
            $this->downloads->revokeForClient($clientId);
        }

        $now = now();
        OAuthAccessToken::query()
            ->where(function (Builder $query) use ($userId, $personalClientIds): void {
                $query->where('user_id', $userId);
                if ($personalClientIds !== []) {
                    $query->orWhereIn('oauth_client_id', $personalClientIds);
                }
            })
            ->whereNull('revoked_at')
            ->update(['revoked_at' => $now]);
        OAuthRefreshToken::query()
            ->where(function (Builder $query) use ($userId, $personalClientIds): void {
                $query->where('user_id', $userId);
                if ($personalClientIds !== []) {
                    $query->orWhereIn('oauth_client_id', $personalClientIds);
                }
            })
            ->whereNull('revoked_at')
            ->update(['revoked_at' => $now, 'used_at' => $now]);
        OAuthAuthorizationCode::query()
            ->where(function (Builder $query) use ($userId, $personalClientIds): void {
                $query->where('user_id', $userId);
                if ($personalClientIds !== []) {
                    $query->orWhereIn('oauth_client_id', $personalClientIds);
                }
            })
            ->whereNull('revoked_at')
            ->update(['revoked_at' => $now]);

        if ($clearLegacyToken) {
            $user->forceFill([
                'api_token' => null,
                'remember_token' => Str::random(60),
            ])->save();
        }
    }

    /**
     * Widerruft alle Download-Grants eines Benutzers nach einer Rechteänderung.
     */
    public function revokeDownloadGrantsForUser(User $user): void
    {
        $userId = $user->getKey();
        if (! is_int($userId) && ! is_string($userId)) {
            return;
        }
        $this->downloads->revokeForUser($userId);
        foreach ($user->tokens()->pluck('id') as $tokenId) {
            if (is_int($tokenId) || is_string($tokenId)) {
                $this->downloads->revokeForPersonalToken($tokenId);
            }
        }
        $accessIds = [];
        foreach (OAuthAccessToken::query()->where('user_id', $userId)->pluck('id') as $accessId) {
            if (is_int($accessId) || is_string($accessId)) {
                $accessIds[] = $accessId;
            }
        }
        if ($accessIds !== []) {
            $this->downloads->revokeForOAuthAccessTokenIds($accessIds);
        }
    }
}
