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

use App\Rules\Seatable;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Tests\TestCase;

class SeatableRuleTest extends TestCase
{
    /**
     * Ensure the rule fulfils the basic Laravel validation contract.
     */
    public function test_implements_validation_rule_interface(): void
    {
        $interfaces = class_implements(new Seatable);
        self::assertIsArray($interfaces);
        self::assertContains(ValidationRule::class, $interfaces);
    }

    /**
     * Ensure the rule can receive the complete validation data set.
     */
    public function test_implements_data_aware_rule_interface(): void
    {
        $interfaces = class_implements(new Seatable);
        self::assertIsArray($interfaces);
        self::assertContains(DataAwareRule::class, $interfaces);
    }

    /**
     * Ensure supplying validation data returns the same rule instance.
     */
    public function test_set_data_returns_self(): void
    {
        $rule = new Seatable('booking_id');
        $result = $rule->setData(['service_id' => 1, 'booking_id' => null]);
        $this->assertSame($rule, $result);
    }

    /**
     * Ensure the constructor stores the configured booking ID field name.
     */
    public function test_constructor_accepts_booking_id_key(): void
    {
        $rule = new Seatable('booking_id');
        $property = new \ReflectionProperty(Seatable::class, 'bookingIdKey');
        self::assertSame('booking_id', $property->getValue($rule));
    }

    /**
     * Ensure the rule defaults to creating a new booking when no field name is given.
     */
    public function test_constructor_without_booking_id_key(): void
    {
        $rule = new Seatable;
        $property = new \ReflectionProperty(Seatable::class, 'bookingIdKey');
        self::assertNull($property->getValue($rule));
    }
}
