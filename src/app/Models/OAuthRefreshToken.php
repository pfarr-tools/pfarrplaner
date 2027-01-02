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
 * Gehashter, rotierender OAuth-Refresh-Token innerhalb einer Token-Familie.
 *
 * @property int $id
 * @property string $token_hash
 * @property string $family_id
 * @property int $oauth_client_id
 * @property int $user_id
 * @property list<string> $scopes
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $used_at
 * @property CarbonInterface|null $revoked_at
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 */
class OAuthRefreshToken extends Model
{
    /** @var string */
    protected $table = 'oauth_refresh_tokens';

    /** @var list<string> */
    protected $fillable = [
        'token_hash',
        'family_id',
        'oauth_client_id',
        'user_id',
        'scopes',
        'expires_at',
        'used_at',
        'revoked_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'scopes' => 'array',
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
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
     * Liefert die delegierende Person.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
