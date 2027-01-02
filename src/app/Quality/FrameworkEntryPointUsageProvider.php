<?php

declare(strict_types=1);

namespace App\Quality;

use ReflectionClassConstant;
use ReflectionMethod;
use ShipMonk\PHPStan\DeadCode\Provider\ReflectionBasedMemberUsageProvider;

/**
 * Marks members of framework-driven classes as used.
 *
 * Laravel resolves controllers, policies, models, observers, casts, commands,
 * reports and many domain classes dynamically (routes, Blade, config, class
 * name strings). The dead code detector cannot see those call sites.
 */
final class FrameworkEntryPointUsageProvider extends ReflectionBasedMemberUsageProvider
{
    /** @var list<string> Namespaces with framework-driven method calls. */
    private const ENTRY_NAMESPACES = [
        'App\\Architecture\\',
        'App\\Audit\\',
        'App\\Calendar\\Contracts\\',
        'App\\Calendar\\Exports\\',
        'App\\Calendar\\Data\\',
        'App\\Calendar\\Projectors\\',
        'App\\Calendar\\Serialization\\',
        'App\\Calendar\\Services\\',
        'App\\Calendar\\Support\\',
        'App\\CalDAV\\',
        'App\\Actions\\',
        'App\\Attachments\\',
        'App\\Calendars\\',
        'App\\CalendarLinks\\',
        'App\\Casts\\',
        'App\\Composers\\',
        'App\\Console\\',
        'App\\Contracts\\',
        'App\\DAV\\',
        'App\\Documents\\',
        'App\\Events\\',
        'App\\Exports\\',
        'App\\FileFormats\\',
        'App\\GraphQL\\',
        'App\\Helpers\\',
        'App\\HomeScreens\\',
        'App\\HomeScreen\\',
        'App\\Http\\',
        'App\\Maintenance\\',
        'App\\Imports\\',
        'App\\Inputs\\',
        'App\\Integrations\\',
        'App\\Jobs\\',
        'App\\Listeners\\',
        'App\\Liturgy\\',
        'App\\Mail\\',
        'App\\Misc\\',
        'App\\Models\\',
        'App\\Notifications\\',
        'App\\Observers\\',
        'App\\Outbox\\',
        'App\\Publications\\',
        'App\\Policies\\',
        'App\\Providers\\',
        'App\\Reports\\',
        'App\\Rules\\',
        'App\\Seating\\',
        'App\\Services\\',
        'App\\StudyHelpers\\',
        'App\\Tools\\',
        'App\\Traits\\',
        'App\\UI\\',
        'Database\\Seeders\\',
        'App\\Workflows\\',
        'Tests\\',
    ];

    /**
     * @return bool Ob die Methode als verwendet gilt.
     */
    protected function shouldMarkMethodAsUsed(ReflectionMethod $method): bool
    {
        // Eloquent resolves accessors and mutators by naming convention.
        if (preg_match('/^(get|set).+Attribute$/', $method->getName()) === 1) {
            return true;
        }

        return $this->isEntryPoint($method->getDeclaringClass()->getName());
    }

    /**
     * @return bool Ob die Konstante als verwendet gilt.
     */
    protected function shouldMarkConstantAsUsed(ReflectionClassConstant $constant): bool
    {
        return $this->isEntryPoint($constant->getDeclaringClass()->getName());
    }

    /**
     * @param  string  $className  Voll qualifizierter Klassenname.
     * @return bool Ob die Klasse dynamisch verwendet wird.
     */
    private function isEntryPoint(string $className): bool
    {
        foreach (self::ENTRY_NAMESPACES as $prefix) {
            if (str_starts_with($className, $prefix)) {
                return true;
            }
        }

        // Historical migrations declare plain global classes and are loaded by
        // file name, so no runtime class exists to reflect.
        if (! str_contains($className, '\\')) {
            return true;
        }

        if (! class_exists($className) && ! trait_exists($className) && ! interface_exists($className)) {
            return false;
        }

        try {
            $fileName = (new \ReflectionClass($className))->getFileName();
        } catch (\ReflectionException) {
            return false;
        }

        return $fileName !== false && (
            str_contains($fileName, '/database/migrations/')
            || str_contains($fileName, '/app/Traits/')
        );
    }
}
