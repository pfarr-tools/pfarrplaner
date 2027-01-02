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
 * Kurzlebiger, gehashter OAuth-Autorisierungscode mit PKCE-Bindung.
 *
 * @property int $id
 * @property string $code_hash
 * @property int $oauth_client_id
 * @property int $user_id
 * @property string $redirect_uri
 * @property list<string> $scopes
 * @property string $code_challenge
 * @property string $code_challenge_method
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $used_at
 * @property CarbonInterface|null $revoked_at
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 */
class OAuthAuthorizationCode extends Model
{
    /** @var string */
    protected $table = 'oauth_authorization_codes';

    /** @var list<string> */
    protected $fillable = [
        'code_hash',
        'oauth_client_id',
        'user_id',
        'redirect_uri',
        'scopes',
        'code_challenge',
        'code_challenge_method',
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
        'code_hash',
    ];

    /**
     * Liefert den Client des Autorisierungscodes.
     *
     * @return BelongsTo<OAuthClient, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(OAuthClient::class, 'oauth_client_id');
    }

    /**
     * Liefert die handelnde Person des Autorisierungscodes.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
