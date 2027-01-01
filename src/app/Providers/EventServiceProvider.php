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

namespace App\Providers;

use App\Events\AbsenceUpdated;
use App\Listeners\PingInstancesRegistry;
use App\Models\Calendar\ServiceRecurrenceException;
use App\Models\Leave\Absence;
use App\Models\Rites\Baptism;
use App\Models\Rites\Funeral;
use App\Models\Rites\Wedding;
use App\Models\Service;
use App\Observers\AbsenceWorkflowHistoryObserver;
use App\Observers\CalendarProjectionObserver;
use App\Observers\EventRecurrenceObserver;
use App\Observers\ServiceRealtimeObserver;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

/**
 * Class EventServiceProvider
 */
class EventServiceProvider extends ServiceProvider
{
    /**
     * The event listener mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
        'App\Events\AbsenceDemanded' => [
            'App\Listeners\SendApprovalNotification',
        ],
        'App\Events\AbsenceApproved' => [
            'App\Listeners\SendApprovalNotification',
        ],
        'App\Events\AbsenceRejected' => [
            'App\Listeners\SendRejectionNotification',
        ],
        AbsenceUpdated::class => [
        ],
        Login::class => [
            PingInstancesRegistry::class,
        ],
    ];

    /**
     * The subscriber classes to register.
     *
     * @var array<int, string>
     */
    protected $subscribe = [
    ];

    /** Register model observers used by the application. */
    public function boot(): void
    {
        Service::observe(CalendarProjectionObserver::class);
        Service::observe(EventRecurrenceObserver::class);
        Service::observe(ServiceRealtimeObserver::class);
        ServiceRecurrenceException::observe(CalendarProjectionObserver::class);
        Absence::observe(CalendarProjectionObserver::class);
        Absence::observe(AbsenceWorkflowHistoryObserver::class);
        Baptism::observe(CalendarProjectionObserver::class);
        Funeral::observe(CalendarProjectionObserver::class);
        Wedding::observe(CalendarProjectionObserver::class);
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     *
     * @return bool
     */
    public function shouldDiscoverEvents()
    {
        return true;
    }

    /**
     * Get the listener directories that should be used to discover events.
     *
     * @return list<string>
     */
    protected function discoverEventsWithin()
    {
        return [
            $this->app->path('Listeners'),
            $this->app->path('Integrations'),
            $this->app->path('Calendars/Listeners'),
        ];
    }
}
