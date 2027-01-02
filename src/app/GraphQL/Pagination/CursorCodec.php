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

namespace App\GraphQL\Pagination;

use App\GraphQL\GraphqlError;

/**
 * Kodiert und validiert opake Cursor für die begrenzte Offset-Paginierung.
 */
final class CursorCodec
{
    /**
     * Erzeugt einen opaken Cursor für die nächste Position.
     */
    public static function encode(int $offset): string
    {
        return rtrim(strtr(base64_encode('v1:offset:'.(string) max(0, $offset)), '+/', '-_'), '=');
    }

    /**
     * Liest die Offset-Position aus einem Cursor und begrenzt sie.
     */
    public static function decode(?string $cursor, int $maximumOffset): int
    {
        if ($cursor === null || $cursor === '') {
            return 0;
        }
        $padded = str_pad(strtr($cursor, '-_', '+/'), (int) ceil(strlen($cursor) / 4) * 4, '=', STR_PAD_RIGHT);
        $decoded = base64_decode($padded, true);
        if (! is_string($decoded) || ! str_starts_with($decoded, 'v1:offset:')) {
            throw GraphqlError::invalidArgument('Ungültiger Cursor.');
        }
        $raw = substr($decoded, strlen('v1:offset:'));
        if ($raw === '' || ! ctype_digit($raw)) {
            throw GraphqlError::invalidArgument('Ungültiger Cursor.');
        }
        $offset = (int) $raw;
        if ($offset > $maximumOffset) {
            throw GraphqlError::invalidArgument('Der Cursor liegt außerhalb des zulässigen Bereichs.');
        }

        return $offset;
    }
}
