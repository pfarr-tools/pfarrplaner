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

use App\Rules\SeatableFixed;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Tests\TestCase;

class SeatableFixedRuleTest extends TestCase
{
    /** Die Regel erfüllt die allgemeine Laravel-Validierungsregel-Schnittstelle. */
    public function test_implements_validation_rule_interface(): void
    {
        /** @var class-string $ruleClass Schnittstellenname für die Laufzeitprüfung. */
        $ruleClass = ValidationRule::class;
        $this->assertInstanceOf($ruleClass, new SeatableFixed);
    }

    /** Die Regel erfüllt die datenabhängige Validierungsregel-Schnittstelle. */
    public function test_implements_data_aware_rule_interface(): void
    {
        /** @var class-string $ruleClass Schnittstellenname für die Laufzeitprüfung. */
        $ruleClass = DataAwareRule::class;
        $this->assertInstanceOf($ruleClass, new SeatableFixed);
    }

    /** setData() gibt dieselbe Regelinstanz zum Verketten zurück. */
    public function test_set_data_returns_self(): void
    {
        $rule = new SeatableFixed('booking_id');
        $result = $rule->setData(['service_id' => 1, 'booking_id' => null]);
        $this->assertSame($rule, $result);
    }

    /** Der Konstruktor akzeptiert einen Schlüssel für die Buchungs-ID. */
    public function test_constructor_accepts_booking_id_key(): void
    {
        /** @var class-string $ruleClass Erwartete Klasse für die Laufzeitprüfung. */
        $ruleClass = SeatableFixed::class;
        $rule = new SeatableFixed('booking_id');
        $this->assertInstanceOf($ruleClass, $rule);
    }

    /** Der Konstruktor funktioniert auch ohne expliziten Buchungs-ID-Schlüssel. */
    public function test_constructor_without_booking_id_key(): void
    {
        /** @var class-string $ruleClass Erwartete Klasse für die Laufzeitprüfung. */
        $ruleClass = SeatableFixed::class;
        $rule = new SeatableFixed;
        $this->assertInstanceOf($ruleClass, $rule);
    }
}
