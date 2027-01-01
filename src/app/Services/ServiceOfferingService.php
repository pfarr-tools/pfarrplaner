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

namespace App\Services;

use App\Models\Service;

/**
 * Ermittelt Kollekten- und Opferangaben eines Gottesdienstes inklusive
 * Gemeinde-Standardwerten für reguläre Gottesdienste sowie Trauerfeiern und
 * Trauungen.
 */
class ServiceOfferingService
{
    /**
     * Formatiert den Opferzweck inklusive Opferart.
     */
    public function offeringText(Service $service): string
    {
        $type = $service->offering_type;
        $suffix = $type !== null && $type !== '' ? ' ('.$type.')' : '';

        return $this->offeringGoal($service).$suffix;
    }

    /**
     * Liefert den wirksamen Opferzweck samt Gemeinde-Standardwerten.
     */
    public function offeringGoal(Service $service): string
    {
        $goal = $service->offering_goal;
        if (is_string($goal) && trim($goal) !== '') {
            return $goal;
        }

        return $this->defaultValues($service)['goal'];
    }

    /**
     * Liefert die wirksame Opferbeschreibung samt Gemeinde-Standardwerten.
     */
    public function offeringDescription(Service $service): string
    {
        $description = $service->offering_description;
        if (is_string($description) && trim($description) !== '') {
            return $description;
        }

        return $this->defaultValues($service)['description'];
    }

    /**
     * Füllt leere Opferfelder aus den Gemeinde-Standardwerten.
     */
    public function setDefaultValues(Service $service): void
    {
        if ($service->city === null) {
            return;
        }
        $goal = $service->offering_goal;
        if ($goal === null || $goal === '') {
            $defaults = $this->defaultValues($service);
            $service->offering_goal = $defaults['goal'];
            $service->offering_description = $defaults['description'];
        }
    }

    /**
     * Liefert die Opfer-URL mit Rückfall auf die Gemeinde-Konfiguration.
     */
    public function offeringsUrl(Service $service): string
    {
        $ownUrl = $service->getAttributes()['offerings_url'] ?? null;
        if (is_string($ownUrl) && $ownUrl !== '') {
            return $ownUrl;
        }
        $city = $service->city;

        return is_object($city) && isset($city->default_offering_url) && is_string($city->default_offering_url)
            ? $city->default_offering_url
            : '';
    }

    /**
     * Ermittelt Standardwerte aus der Gemeinde unter Beachtung von Trauerfeiern und Trauungen.
     *
     * @return array{goal: string, description: string}
     */
    private function defaultValues(Service $service): array
    {
        $city = $service->city;
        if ($city === null) {
            return ['goal' => '', 'description' => ''];
        }

        if ($service->funerals->count() > 0) {
            $funeralGoal = $city->getAttribute('default_funeral_offering_goal');
            if (is_string($funeralGoal) && $funeralGoal !== '') {
                $funeralDescription = $city->getAttribute('default_funeral_offering_description');

                return [
                    'goal' => $funeralGoal,
                    'description' => is_string($funeralDescription) ? $funeralDescription : '',
                ];
            }
        }

        if ($service->weddings->count() > 0) {
            $weddingGoal = $city->getAttribute('default_wedding_offering_goal');
            if (is_string($weddingGoal) && $weddingGoal !== '') {
                $weddingDescription = $city->getAttribute('default_wedding_offering_description');

                return [
                    'goal' => $weddingGoal,
                    'description' => is_string($weddingDescription) ? $weddingDescription : '',
                ];
            }
        }

        $cityGoal = $city->getAttribute('default_offering_goal');
        if (is_string($cityGoal) && $cityGoal !== '') {
            $cityDescription = $city->getAttribute('default_offering_description');

            return [
                'goal' => $cityGoal,
                'description' => is_string($cityDescription) ? $cityDescription : '',
            ];
        }

        return ['goal' => '', 'description' => ''];
    }
}
