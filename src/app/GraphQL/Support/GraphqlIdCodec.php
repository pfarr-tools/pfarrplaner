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

namespace App\GraphQL\Support;

/**
 * Kodiert stabile, typisierte und opake GraphQL-IDs.
 *
 * Die kodierte Form ist ausschließlich ein interner Vertrag und darf von
 * Clients weder zerlegt noch selbst erzeugt werden.
 */
final class GraphqlIdCodec
{
    /**
     * Erzeugt eine opake ID für Typ und fachliche Kennung.
     *
     * @param  string  $type  Stabiler Typname der API.
     * @param  int|string  $rawId  Fachliche Kennung oder UUID.
     */
    public static function encode(string $type, int|string $rawId): string
    {
        $payload = 'v1:'.$type.':'.(string) $rawId;

        return rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');
    }

    /**
     * Dekodiert eine opake ID nur für den erwarteten Typ.
     *
     * @param  string  $type  Erwarteter Typname der API.
     * @param  string  $opaqueId  Vom Client gelieferte ID.
     * @return string|null Rohe Kennung oder null bei ungültiger Form.
     */
    public static function decode(string $type, string $opaqueId): ?string
    {
        if ($opaqueId === '' || strlen($opaqueId) > 512) {
            return null;
        }
        $padded = str_pad(strtr($opaqueId, '-_', '+/'), (int) ceil(strlen($opaqueId) / 4) * 4, '=', STR_PAD_RIGHT);
        $decoded = base64_decode($padded, true);
        if (! is_string($decoded)) {
            return null;
        }
        $prefix = 'v1:'.$type.':';
        if (! str_starts_with($decoded, $prefix)) {
            return null;
        }
        $raw = substr($decoded, strlen($prefix));

        return $raw === '' ? null : $raw;
    }

    /**
     * Dekodiert eine ganzzahlige Kennung nur für den erwarteten Typ.
     *
     * @param  string  $type  Erwarteter Typname der API.
     * @param  string  $opaqueId  Vom Client gelieferte ID.
     */
    public static function decodeInt(string $type, string $opaqueId): ?int
    {
        $raw = self::decode($type, $opaqueId);
        if ($raw === null || ! ctype_digit($raw)) {
            return null;
        }

        return (int) $raw;
    }
}
