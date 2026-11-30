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

namespace Tests\Unit\Rules;

use App\Rules\PhoneNumber;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Translation\PotentiallyTranslatedString;
use Tests\TestCase;

class PhoneNumberRuleTest extends TestCase
{
    /**
     * Führt die Telefonnummernregel aus und meldet, ob sie den Wert akzeptiert.
     *
     * @param  mixed  $value  Zu prüfender Wert.
     * @return bool True, wenn die Regel keinen Fehler gemeldet hat.
     */
    private function runRule(mixed $value): bool
    {
        $failed = false;
        $fail = function (string $message, ?string $value = null) use (&$failed): PotentiallyTranslatedString {
            $failed = true;
            /** @var Translator $translator */
            $translator = app('translator');

            return new PotentiallyTranslatedString($message, $translator);
        };
        (new PhoneNumber)->validate('phone', $value, $fail);

        return ! $failed;
    }

    /** Prüft, dass gültige Telefonnummern akzeptiert werden. */
    public function test_valid_phone_numbers(): void
    {
        $this->assertTrue($this->runRule('+49 7433 12345'));
        $this->assertTrue($this->runRule('07433/12345'));
        $this->assertTrue($this->runRule('0800 000 0000'));
        $this->assertTrue($this->runRule('(07433) 12345'));
    }

    /** Prüft, dass ungültige Telefonnummern zurückgewiesen werden. */
    public function test_invalid_phone_numbers(): void
    {
        $this->assertFalse($this->runRule('abc'));
        $this->assertFalse($this->runRule('123'));
        $this->assertFalse($this->runRule(''));
    }
}
