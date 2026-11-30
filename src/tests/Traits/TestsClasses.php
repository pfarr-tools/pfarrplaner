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

namespace Tests\Traits;

use PHPUnit\Framework\Assert;

trait TestsClasses
{
    /**
     * Assert that a class name resolves to an existing class.
     *
     * @param  string  $class  Fully qualified class name to check.
     */
    public function assertClassExists(string $class): void
    {
        Assert::assertTrue(class_exists($class), 'Class '.$class.' does not exist');
    }

    /**
     * Assert that a name resolves to an existing interface.
     *
     * @param  string  $interface  Fully qualified interface name to check.
     */
    public function assertInterfaceExists(string $interface): void
    {
        Assert::assertTrue(interface_exists($interface), 'Interface '.$interface.' does not exist');
    }

    /**
     * Assert that an object or class name inherits from the expected class.
     *
     * @param  string  $expectedClass  Fully qualified parent class or interface.
     * @param  object|string  $actualClass  Object or class name whose ancestry is checked.
     */
    public function assertIsSubClassOf(string $expectedClass, object|string $actualClass): void
    {
        Assert::assertTrue(is_subclass_of($actualClass, $expectedClass));
    }

    /**
     * Assert that a value is an instance of the expected class or interface.
     *
     * @param  string  $expectedClass  Fully qualified class or interface name.
     * @param  object|string  $actualClass  Object or class name to check.
     */
    public function assertIsA(string $expectedClass, object|string $actualClass): void
    {
        $actualName = is_object($actualClass) ? get_class($actualClass) : $actualClass;
        Assert::assertTrue(is_a($actualClass, $expectedClass, true), $actualName.' is not a '.$expectedClass);
    }
}
