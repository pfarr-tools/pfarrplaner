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
 * Kurzlebige, gehashte Downloadfreigabe für genau ein Dokument und einen Zugriffskontext.
 *
 * @property int $id
 * @property string $token_hash
 * @property int $document_artifact_id
 * @property string $auth_context_hash
 * @property string $auth_token_type
 * @property int|null $auth_token_id
 * @property int|null $user_id
 * @property int|null $oauth_client_id
 * @property int|null $organization_id
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $revoked_at
 * @property CarbonInterface|null $redeemed_at
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 */
class GraphqlDocumentDownloadGrant extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'token_hash',
        'document_artifact_id',
        'auth_context_hash',
        'auth_token_type',
        'auth_token_id',
        'user_id',
        'oauth_client_id',
        'organization_id',
        'expires_at',
        'revoked_at',
        'redeemed_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
        'redeemed_at' => 'datetime',
    ];

    /** @var list<string> */
    protected $hidden = [
        'token_hash',
    ];

    /**
     * Liefert das gebundene Dokumentartefakt.
     *
     * @return BelongsTo<DocumentArtifact, $this>
     */
    public function artifact(): BelongsTo
    {
        return $this->belongsTo(DocumentArtifact::class, 'document_artifact_id');
    }

    /**
     * Liefert die zugeordnete Person, sofern vorhanden.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Liefert den zugeordneten OAuth-Client, sofern vorhanden.
     *
     * @return BelongsTo<OAuthClient, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(OAuthClient::class, 'oauth_client_id');
    }

    /**
     * Liefert die gebundene Organisation, sofern vorhanden.
     *
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
