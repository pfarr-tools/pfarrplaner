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

namespace App\Observers;

use App\Calendar\Services\CalendarProjectionService;
use App\Calendar\Services\RecurrenceMaterializationService;
use App\Models\Calendar\ServiceRecurrenceException;
use App\Models\Leave\Absence;
use App\Models\Rites\Baptism;
use App\Models\Rites\Funeral;
use App\Models\Rites\Wedding;
use App\Models\Scopes\ServicesOnlyScope;
use App\Models\Service;
use Illuminate\Database\Eloquent\Model;

/**
 * Synchronisiert fachliche Kalenderquellen nach Änderungen mit dem Read Model.
 */
class CalendarProjectionObserver
{
    /**
     * Erzeugt den Observer mit dem Projektionsdienst.
     */
    public function __construct(private readonly CalendarProjectionService $projection) {}

    /**
     * Projiziert eine neu angelegte oder geänderte Quelle.
     */
    public function saved(Model $model): void
    {
        $this->project($model);
    }

    /**
     * Entfernt den projizierten Eintrag nach dem Löschen einer Quelle.
     */
    public function deleted(Model $model): void
    {
        $this->project($model);
    }

    /**
     * Projiziert eine wiederhergestellte Quelle.
     */
    public function restored(Model $model): void
    {
        $this->project($model);
    }

    /**
     * Entfernt den projizierten Eintrag nach dem endgültigen Löschen.
     */
    public function forceDeleted(Model $model): void
    {
        $this->project($model);
    }

    /**
     * Ermittelt den Quellalias und stößt die Einzelprojektion an.
     */
    private function project(Model $model): void
    {
        if (config('calendar.auto_project', true) !== true) {
            return;
        }
        if ($model instanceof ServiceRecurrenceException) {
            $serviceId = $model->service_id;
            if (is_int($serviceId) || is_string($serviceId)) {
                $this->projection->projectSource('service', (string) $serviceId);
                $service = Service::query()
                    ->withoutGlobalScope(ServicesOnlyScope::class)
                    ->find($serviceId);
                if ($service instanceof Service) {
                    app(RecurrenceMaterializationService::class)->sync($service);
                }
            }

            return;
        }
        $sourceType = match (true) {
            $model instanceof Service => 'service',
            $model instanceof Absence => 'absence',
            $model instanceof Baptism => 'baptism',
            $model instanceof Funeral => 'funeral',
            $model instanceof Wedding => 'wedding',
            default => null,
        };
        if ($sourceType === null) {
            return;
        }
        $key = $model->getKey();
        if (! is_int($key) && ! is_string($key)) {
            return;
        }
        $this->projection->projectSource($sourceType, (string) $key);
    }
}
