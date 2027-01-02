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

namespace App\Models;

use App\Models\People\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Gehashter, kurzlebiger OAuth-2.0-Access-Token mit Read-only-Scopes.
 *
 * @property int $id
 * @property string $token_hash
 * @property string|null $family_id
 * @property int $oauth_client_id
 * @property int|null $user_id
 * @property int|null $organization_id
 * @property list<string> $scopes
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $revoked_at
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 */
class OAuthAccessToken extends Model
{
    /** @var string */
    protected $table = 'oauth_access_tokens';

    /** @var list<string> */
    protected $fillable = [
        'token_hash',
        'family_id',
        'oauth_client_id',
        'user_id',
        'organization_id',
        'scopes',
        'expires_at',
        'revoked_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'scopes' => 'array',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    /** @var list<string> */
    protected $hidden = [
        'token_hash',
    ];

    /**
     * Liefert den ausstellenden Client.
     *
     * @return BelongsTo<OAuthClient, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(OAuthClient::class, 'oauth_client_id');
    }

    /**
     * Liefert die delegierende Person bei Authorization-Code-Tokens.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Liefert die gebundene Organisation bei Client-Credentials-Tokens.
     *
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Prüft, ob der Token aktiv und nicht abgelaufen ist.
     */
    public function isUsable(): bool
    {
        return $this->revoked_at === null
            && $this->expires_at->isFuture();
    }
}
