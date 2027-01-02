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
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Registrierter OAuth-2.0-Client für delegierte Benutzer- oder Organisationszugriffe.
 *
 * @property int $id
 * @property string $client_id
 * @property string $name
 * @property string|null $secret_hash
 * @property string $token_endpoint_auth_method
 * @property list<string>|null $grant_types
 * @property list<string>|null $redirect_uris
 * @property list<string>|null $scopes
 * @property int|null $organization_id
 * @property int|null $created_by_user_id
 * @property bool $active
 * @property CarbonInterface|null $secret_rotated_at
 * @property CarbonInterface|null $revoked_at
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 */
class OAuthClient extends Model
{
    /** @var string */
    protected $table = 'oauth_clients';

    /** @var list<string> */
    protected $fillable = [
        'client_id',
        'name',
        'secret_hash',
        'token_endpoint_auth_method',
        'grant_types',
        'redirect_uris',
        'scopes',
        'organization_id',
        'created_by_user_id',
        'active',
        'secret_rotated_at',
        'revoked_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'grant_types' => 'array',
        'redirect_uris' => 'array',
        'scopes' => 'array',
        'organization_id' => 'integer',
        'active' => 'boolean',
        'secret_rotated_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    /** @var list<string> */
    protected $hidden = [
        'secret_hash',
    ];

    /**
     * Liefert die Organisation eines organisationsgebundenen Dienstkontos.
     *
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Liefert die Person, die den Client angelegt hat.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Liefert die ausgestellten Access-Tokens des Clients.
     *
     * @return HasMany<OAuthAccessToken, $this>
     */
    public function accessTokens(): HasMany
    {
        return $this->hasMany(OAuthAccessToken::class);
    }

    /**
     * Liefert die ausgestellten Refresh-Tokens des Clients.
     *
     * @return HasMany<OAuthRefreshToken, $this>
     */
    public function refreshTokens(): HasMany
    {
        return $this->hasMany(OAuthRefreshToken::class);
    }

    /**
     * Liefert die noch nicht verwendeten Autorisierungscodes des Clients.
     *
     * @return HasMany<OAuthAuthorizationCode, $this>
     */
    public function authorizationCodes(): HasMany
    {
        return $this->hasMany(OAuthAuthorizationCode::class);
    }

    /**
     * Prüft, ob der Client aktiv, nicht widerrufen und konsistent konfiguriert ist.
     */
    public function isUsable(): bool
    {
        return $this->active
            && $this->revoked_at === null
            && $this->hasConsistentCredentialConfiguration();
    }

    /**
     * Prüft, ob Authentifizierungsmethode und Secret-Speicherung zusammenpassen.
     */
    public function hasConsistentCredentialConfiguration(): bool
    {
        if (! in_array($this->token_endpoint_auth_method, [
            'none',
            'client_secret_basic',
            'client_secret_post',
        ], true)) {
            return false;
        }
        if (! $this->isUsableStringList($this->grant_types)
            || ! $this->isUsableStringList($this->scopes)) {
            return false;
        }
        if ($this->isPublic()) {
            return $this->secret_hash === null;
        }

        return is_string($this->secret_hash)
            && preg_match('/^[a-f0-9]{64}$/', $this->secret_hash) === 1;
    }

    /**
     * Prüft, ob ein JSON-Feld eine nichtleere Liste von Zeichenketten enthält.
     */
    private function isUsableStringList(mixed $value): bool
    {
        if (! is_array($value) || $value === []) {
            return false;
        }
        foreach ($value as $item) {
            if (! is_string($item) || $item === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Liefert die erlaubten Grant-Typen in stabiler Reihenfolge.
     *
     * @return list<string>
     */
    public function allowedGrantTypes(): array
    {
        $grantTypes = $this->grant_types;

        return is_array($grantTypes) ? array_values(array_filter($grantTypes, 'is_string')) : [];
    }

    /**
     * Prüft, ob der Client einen bestimmten Grant-Typ nutzen darf.
     */
    public function allowsGrantType(string $grantType): bool
    {
        return in_array($grantType, $this->allowedGrantTypes(), true);
    }

    /**
     * Prüft, ob der Client ein öffentlicher PKCE-Client ohne Secret ist.
     */
    public function isPublic(): bool
    {
        return $this->token_endpoint_auth_method === 'none';
    }

    /**
     * Liefert den Anzeigenamen für die Zustimmungsseite.
     */
    public function displayName(): string
    {
        return $this->name;
    }

    /**
     * Liefert die erlaubten Scopes in stabiler Reihenfolge.
     *
     * @return list<string>
     */
    public function allowedScopes(): array
    {
        $scopes = $this->scopes;

        return is_array($scopes) ? array_values(array_filter($scopes, 'is_string')) : [];
    }

    /**
     * Liefert die erlaubten Redirect-URIs in stabiler Reihenfolge.
     *
     * @return list<string>
     */
    public function allowedRedirectUris(): array
    {
        $uris = $this->redirect_uris;

        return is_array($uris) ? array_values(array_filter($uris, 'is_string')) : [];
    }
}
