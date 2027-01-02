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

namespace App\GraphQL\Auth;

use App\GraphQL\GraphqlError;
use App\Models\OAuthClient;
use App\Models\Organization;
use App\Models\People\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Aufgelöste Identität, Scopes und organisatorischer Geltungsbereich eines GraphQL-Aufrufs.
 *
 * Der Kontext wird pro Anfrage frisch aus der Datenbank aufgebaut und nie
 * prozessweit zwischengespeichert. Entzogene Rechte oder Tokens wirken damit
 * auch unter Octane sofort.
 */
final readonly class GraphqlAuthContext
{
    /**
     * Erzeugt den unveränderlichen Anfragekontext.
     *
     * @param  string  $tokenType  `oauth_access` oder `personal_access`.
     * @param  int|null  $tokenId  Kennung des konkreten Tokens für Bindung und Audit.
     * @param  User|null  $user  Handelnde Person bei delegierten oder persönlichen Tokens.
     * @param  OAuthClient|null  $client  Ausstellender Client bei OAuth-Tokens.
     * @param  Organization|null  $organization  Gebundene Organisation bei Dienstkonten.
     * @param  list<GraphqlScope>  $scopes  Effektiv erlaubte Lesescopes.
     */
    public function __construct(
        public string $tokenType,
        public ?int $tokenId,
        public ?User $user,
        public ?OAuthClient $client,
        public ?Organization $organization,
        public array $scopes,
    ) {}

    /**
     * Prüft, ob ein Lesescope vorhanden ist.
     */
    public function hasScope(GraphqlScope $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }

    /**
     * Erzwingt einen Lesescope und wirft bei fehlender Berechtigung einen sicheren Fehler.
     */
    public function requireScope(GraphqlScope $scope): void
    {
        if (! $this->hasScope($scope)) {
            throw GraphqlError::forbidden('Der benötigte Lesescope fehlt.');
        }
    }

    /**
     * Kennzeichnet organisatorische Dienstkonten ohne handelnde Einzelperson.
     */
    public function isServiceAccount(): bool
    {
        return $this->organization !== null && $this->user === null;
    }

    /**
     * Liefert die stabilen Scope-Werte in fachlicher Reihenfolge.
     *
     * @return list<string>
     */
    public function scopeStrings(): array
    {
        $values = [];
        foreach ($this->scopes as $scope) {
            $values[] = $scope->value;
        }

        return $values;
    }

    /**
     * Liefert die Subjektart für Client-Antworten.
     */
    public function subjectType(): string
    {
        if ($this->user instanceof User) {
            return 'user';
        }
        if ($this->organization instanceof Organization) {
            return 'service_account';
        }

        return 'client';
    }

    /**
     * Liefert einen stabilen Subjektschlüssel ohne persönliche Daten.
     */
    public function subjectKey(): string
    {
        if ($this->user instanceof User) {
            $id = $this->user->getKey();
            $userId = is_int($id) || is_string($id) ? (string) $id : '';

            return 'user:'.$userId;
        }
        if ($this->organization instanceof Organization) {
            return 'organization:'.$this->organization->uuid;
        }

        return 'client:'.($this->client->client_id ?? '');
    }

    /**
     * Liefert einen deterministischen Bindungswert für Downloadlinks und Audit.
     */
    public function bindingHash(): string
    {
        return hash('sha256', implode('|', [
            $this->tokenType,
            (string) ($this->tokenId ?? 0),
            $this->subjectKey(),
            $this->client->client_id ?? '',
            $this->organization->uuid ?? '',
        ]));
    }

    /**
     * Prüft, ob die gebundene Organisation zum Stichtag aktiv ist.
     */
    public function organizationIsActive(): bool
    {
        $organization = $this->organization;
        if (! $organization instanceof Organization) {
            return true;
        }
        $today = Carbon::now('Europe/Berlin')->toDateString();
        $row = DB::table('organizations')->where('id', $organization->id)->first();
        if ($row === null) {
            return false;
        }
        $validFrom = $row->valid_from;
        $validTo = $row->valid_to;
        if (is_string($validFrom) && $validFrom !== '' && $validFrom > $today) {
            return false;
        }

        return ! (is_string($validTo) && $validTo !== '' && $validTo < $today);
    }
}
