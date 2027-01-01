<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <christoph@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace App\Publications;

use App\Models\Ads\AdConfig;
use App\Models\Calendar\Occurence;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Kapselt die zeitliche Zuordnung von Werbeeinstellungen zu Kalenderterminen.
 */
class AdScheduleService
{
    /**
     * Schränkt eine Terminabfrage auf Termine mit aktiver Werbung eines Kanals ein.
     *
     * @template TModel of Occurence
     *
     * @param  Builder<TModel>  $query  Terminabfrage.
     * @return Builder<TModel>
     */
    public function scopeRunningAt(
        Builder $query,
        string $adChannelSlug,
        Carbon $adDate,
        bool $exactDate = false,
        bool $includeEnded = false,
    ): Builder {
        if (! $includeEnded) {
            $query->where('end', '>=', $adDate);
        }
        $query->whereHas('service', function (Builder $query2) use ($adChannelSlug, $adDate, $exactDate): void {
            $query2->whereHas('adConfigs', function (Builder $query3) use ($adChannelSlug, $adDate, $exactDate): void {
                $query3->where('ad_configs.slug', $adChannelSlug)
                    ->whereRaw(
                        'DATE_SUB(DATE(services.date), INTERVAL ad_configs.offset DAY) '
                        .($exactDate ? '=' : '<=').' ?',
                        [$adDate->toDateString()],
                    );
            });
        });

        return $query;
    }

    /**
     * Prüft, ob für einen Termin eine Werbung des Kanals aktiv ist.
     */
    public function hasRunningAt(
        Occurence $occurence,
        string $adChannelSlug,
        Carbon $adDate,
        bool $exactDate = false,
    ): bool {
        $adConfig = $this->configFor($occurence, $adChannelSlug);
        if ($adConfig === null) {
            return false;
        }
        $start = $occurence->start;
        if (! $start instanceof Carbon) {
            return false;
        }
        $offset = is_numeric($adConfig->offset) ? (int) $adConfig->offset : 0;
        $adStartDate = $start->copy()->subDays($offset)->toDateString();
        $adDateString = $adDate->toDateString();

        return $exactDate
            ? $adStartDate === $adDateString
            : $adStartDate <= $adDateString;
    }

    /**
     * Liefert die Werbekonfiguration für einen Kanal am Termin.
     */
    public function configFor(Occurence $occurence, string $adChannelKey): ?AdConfig
    {
        $event = $occurence->event;
        if (! is_object($event)) {
            return null;
        }

        return $event->adConfigs->firstWhere('slug', $adChannelKey);
    }

    /**
     * Liefert den anzuzeigenden Werbetext für einen Kanal.
     */
    public function textFor(Occurence $occurence, string $adChannelKey, string $defaultTo = ''): string
    {
        $attributes = $occurence->getAttributes();
        $publicationText = $attributes['adPublicationText'] ?? null;
        if (is_string($publicationText) && $publicationText !== '') {
            return $publicationText;
        }
        $adConfig = $this->configFor($occurence, $adChannelKey);
        $adText = $adConfig !== null && is_string($adConfig->ad_text) ? $adConfig->ad_text : '';

        $service = $occurence->service;
        $serviceText = $service === null
            ? ''
            : (is_string($service->ad_text) && $service->ad_text !== ''
                ? $service->ad_text
                : (string) $service->descriptionText());

        return $adText !== '' ? $adText : ($defaultTo !== '' ? $defaultTo : $serviceText);
    }

    /**
     * Liefert den Anzeigetitel aus dem Publikations-Snapshot oder dem Gottesdienst.
     */
    public function titleFor(Occurence $occurence, string $adChannelKey): string
    {
        $attributes = $occurence->getAttributes();
        $publicationTitle = $attributes['adPublicationTitle'] ?? null;
        if (is_string($publicationTitle) && $publicationTitle !== '') {
            return $publicationTitle;
        }
        $service = $occurence->service;

        return $service === null ? '' : (string) $service->titleText(false, true);
    }
}
