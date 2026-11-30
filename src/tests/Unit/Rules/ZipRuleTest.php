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

use App\Rules\Zip;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Translation\PotentiallyTranslatedString;
use Tests\TestCase;

class ZipRuleTest extends TestCase
{
    /**
     * Run the ZIP validation rule and report whether it accepted the value.
     *
     * @param  mixed  $value  Value passed to the rule.
     * @return bool True when the rule produced no validation error.
     */
    private function runRule(mixed $value): bool
    {
        $failed = false;
        $fail = function (string $attribute, ?string $message = null) use (&$failed): PotentiallyTranslatedString {
            $failed = true;

            return new PotentiallyTranslatedString($message ?? '', app(Translator::class));
        };
        (new Zip)->validate('zip', $value, $fail);

        return ! $failed;
    }

    public function test_valid_zip_codes(): void
    {
        $this->assertTrue($this->runRule('72336'));
        $this->assertTrue($this->runRule('01234'));
        $this->assertTrue($this->runRule('99999'));
    }

    public function test_invalid_zip_codes(): void
    {
        $this->assertFalse($this->runRule('1234'));
        $this->assertFalse($this->runRule('123456'));
        $this->assertFalse($this->runRule('00000'));
        $this->assertFalse($this->runRule('abcde'));
        $this->assertFalse($this->runRule(''));
    }
}
