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

namespace App\Publications;

use App\Models\Ads\AdConfig;
use App\Models\People\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

/**
 * Prüft Freigabe und bereinigt strukturierte Publikationsdaten vor der Zustellung.
 *
 * Die Freigabe autorisiert Änderungen an Legacy-Werbekonfigurationen über die
 * bestehende Policy. Datenschutzrelevant erscheinende Schlüssel werden aus
 * Ziel- und Metadaten entfernt, bevor ein unveränderlicher Payload-Snapshot
 * gespeichert oder an einen Adapter übergeben wird.
 */
class PublicationReleaseGuard
{
    /** @var list<string> Schlüsselteile, die auf personenbezogene oder interne Daten hinweisen. */
    private const SENSITIVE_KEY_FRAGMENTS = [
        'internal',
        'remark',
        'note',
        'participant',
        'email',
        'phone',
        'mobile',
        'birth',
        'spouse',
        'address',
        'street',
        'postal',
        'zip',
        'person',
        'user',
    ];

    /**
     * Validiert und bereinigt eine Nutzlast für die Veröffentlichung.
     *
     * @throws RuntimeException Wenn Quelle oder Kanal fehlen oder ungültig sind.
     * @throws AuthorizationException Wenn der Akteur die Quelle nicht veröffentlichen darf.
     */
    public function release(PublicationPayload $payload, ?User $actor = null): PublicationPayload
    {
        $this->assertActorMayRelease($payload, $actor);

        $sourceType = trim($payload->sourceType);
        $sourceId = trim($payload->sourceId);
        $channel = trim($payload->channel);
        if ($sourceType === '' || $sourceId === '' || $channel === '') {
            throw new RuntimeException('Quelle und Kanal sind für eine Publikation erforderlich.');
        }
        if (preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/', $channel) !== 1) {
            throw new RuntimeException('Ungültiger Publikationskanal: '.$channel);
        }

        return new PublicationPayload(
            sourceType: $sourceType,
            sourceId: $sourceId,
            channel: $channel,
            title: $payload->title,
            body: $payload->body,
            target: $this->sanitizeArray($payload->target),
            metadata: $this->sanitizeArray($payload->metadata),
        );
    }

    /**
     * Prüft die Freigabe durch eine bestehende Policy, sofern ein Akteur angegeben ist.
     *
     * @throws AuthorizationException Wenn die Quelle durch den Akteur nicht freigegeben werden darf.
     */
    private function assertActorMayRelease(PublicationPayload $payload, ?User $actor): void
    {
        if ($actor === null || $payload->sourceType !== 'ad_config') {
            return;
        }
        if (! ctype_digit($payload->sourceId)) {
            throw new RuntimeException('Ungültige Quelle der Werbekonfiguration.');
        }
        $config = AdConfig::withTrashed()->find((int) $payload->sourceId);
        if (! $config instanceof AdConfig) {
            throw new RuntimeException('Quelle der Publikation wurde nicht gefunden.');
        }
        Gate::forUser($actor)->authorize('update', $config);
    }

    /**
     * Entfernt sensible Schlüssel rekursiv aus einem assoziativen Array.
     *
     * @param  array<string, mixed>  $data  Rohdaten aus Ziel oder Metadaten.
     * @return array<string, mixed> Bereinigte Daten.
     */
    private function sanitizeArray(array $data): array
    {
        $sanitized = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && $this->isSensitiveKey($key)) {
                continue;
            }
            if (is_array($value)) {
                /** @var array<string, mixed> $value */
                $sanitized[$key] = $this->sanitizeArray($value);

                continue;
            }
            if (is_scalar($value) || $value === null) {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    /**
     * Prüft, ob ein Schlüssel auf sensible Daten hinweist.
     */
    private function isSensitiveKey(string $key): bool
    {
        $normalized = mb_strtolower($key);
        foreach (self::SENSITIVE_KEY_FRAGMENTS as $fragment) {
            if (str_contains($normalized, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
