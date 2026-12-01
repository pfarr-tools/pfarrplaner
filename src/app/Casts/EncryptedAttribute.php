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
 *
 *
 * Pfarrplaner is based on the Laravel framework (https://laravel.com).
 * This file may contain code created by Laravel's scaffolding functions.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Encrypt stored values while accepting plaintext and legacy serialized data on reads.
 *
 * @implements CastsAttributes<mixed, mixed>
 */
class EncryptedAttribute implements CastsAttributes
{
    /** @var Encrypter|null */
    public static $encrypter = null;

    /**
     * @param  string  $key  Configured application key.
     * @return string Decoded binary key.
     */
    private static function parseKey($key)
    {
        if (Str::startsWith($key, 'base64:')) {
            $decoded = base64_decode(Str::after($key, 'base64:'), true);
            if ($decoded === false) {
                throw new \RuntimeException('Ungueltiger base64-kodierter Anwendungsschluessel.');
            }

            return $decoded;
        }

        return $key;
    }

    /**
     * @return Encrypter
     */
    public static function getEncrypter()
    {
        if (self::$encrypter === null) {
            /** @var string $key */
            $key = config('database.key');
            /** @var string $cipher */
            $cipher = config('database.cipher');
            self::$encrypter = new Encrypter(self::parseKey($key), $cipher);
        }

        return self::$encrypter;
    }

    /**
     * @param  mixed  $string  Stored value.
     * @return bool
     */
    private function isEncrypted($string)
    {
        if (! is_string($string)) {
            return false;
        }

        // Strenges Decoding entspricht dem Verhalten von Encrypter::decryptString().
        $decoded = base64_decode($string, true);
        if ($decoded === false) {
            return false;
        }
        $payload = json_decode($decoded, true);

        return is_array($payload) && isset($payload['mac']);
    }

    /**
     * @param  string  $string  Stored value.
     * @return bool
     */
    private function hasObsoleteEncryption($string)
    {
        $prefix = chr(1).chr(2).'__LARAVEL-DATABASE-ENCRYPTED-';

        return substr($string, 0, strlen($prefix)) == $prefix && str_contains($string, chr(4));
    }

    /**
     * @param  string  $string  Legacy encrypted value.
     * @return mixed
     */
    private function decryptObsoleteEncryption($string)
    {
        $offset = strpos($string, chr(4));
        $decrypted = Crypt::decryptString($offset === false ? $string : substr($string, $offset));

        return @unserialize($decrypted, ['allowed_classes' => false]) ?: $decrypted;
    }

    /**
     * Read plaintext, decrypt a string, or restore a legacy serialized value.
     *
     * @param  Model  $model
     * @param  string  $key
     * @param  mixed  $value
     * @param  array<string, mixed>  $attributes
     * @return mixed Plaintext/database value or a value restored from legacy serialization.
     */
    public function get($model, $key, $value, $attributes)
    {
        if (! is_string($value)) {
            return $value;
        }
        if ($this->isEncrypted($value)) {
            return self::getEncrypter()->decryptString($value);
        }
        if ($this->hasObsoleteEncryption($value)) {
            return $this->decryptObsoleteEncryption($value);
        }

        return $value;
    }

    /**
     * Prepare the given value for storage.
     *
     * @param  Model  $model
     * @param  string  $key
     * @param  mixed  $value
     * @param  array<string, mixed>  $attributes
     * @return string
     */
    public function set($model, $key, $value, $attributes)
    {
        return self::encrypt($value);
    }

    /**
     * @param  mixed  $value  Value to encrypt.
     * @return string
     */
    public static function encrypt($value)
    {
        if (! is_string($value) && ! is_null($value)) {
            $value = serialize($value);
        }

        return self::getEncrypter()->encryptString((string) $value);
    }
}
