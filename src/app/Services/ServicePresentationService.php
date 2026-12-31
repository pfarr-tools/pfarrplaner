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

namespace App\Services;

use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Support\Str;
use LogicException;

/**
 * Zentrale, injizierbare Text- und Ortsformatierung für Gottesdienste.
 */
class ServicePresentationService
{
    /**
     * Formatiert den Anzeigetitel inklusive verknüpfter Kasualien.
     */
    public function titleText(Service $service, bool $short = true, bool $skipRites = false): string
    {
        $includeDefaultServiceTitle = true;
        $elements = [];
        $title = $this->stringValue($service->title);
        if ($title !== '') {
            $elements[] = $title;
        }
        if (! $skipRites) {
            $weddingsText = $this->weddingsText($service);
            if ($weddingsText !== '') {
                $elements[] = $weddingsText;
                $includeDefaultServiceTitle = false;
            }
            $funeralsText = $this->funeralsText($service);
            if ($funeralsText !== '') {
                $elements[] = $funeralsText;
                $includeDefaultServiceTitle = false;
            }
            if ($this->baptismsText($service) !== '') {
                if (! Str::contains(Str::lower(implode(' / ', $elements)), 'tauf')) {
                    $elements[] = $service->baptisms->count() > 1 ? 'Taufen' : 'Taufe';
                }
            }
        }
        if ($includeDefaultServiceTitle && count($elements) === 1 && $elements[0] !== $title) {
            $elements[0] = ($short ? 'GD' : 'Gottesdienst').' mit '.$elements[0];
        }

        return implode(' / ', $elements) ?: ($short ? 'GD' : 'Gottesdienst');
    }

    /**
     * Formatiert die Beschreibung inklusive Hinweisen zu Anmeldung und Abendmahl.
     *
     * @param  list<string>  $exclude  Auszulassende Bestandteile.
     */
    public function descriptionText(Service $service, array $exclude = [], bool $excludeBaptismIfNoCandidates = false): string
    {
        $desc = [];
        if ((bool) $service->needs_reservations) {
            $registrationEnd = $service->registration_online_end;
            $desc['needs_reservations'] = $registrationEnd !== null
                ? 'Anmeldung nötig bis '.$registrationEnd->copy()->setTimezone('Europe/Berlin')->format('d.m.Y, H:i').' Uhr'
                : 'Anmeldung nötig';
        }
        if ($service->baptism === true) {
            if (! Str::contains(Str::lower($this->titleText($service)), 'tauf')) {
                if (! $excludeBaptismIfNoCandidates || $service->baptisms->count() > 0) {
                    $desc['baptism'] = $service->baptisms->count() > 0 ? 'mit Taufen' : 'möglicher Taufgottesdienst';
                }
            }
        }
        if ($service->eucharist === true) {
            if (! Str::contains(Str::lower($this->titleText($service)), 'abendmahl')) {
                $desc['eucharist'] = 'mit Abendmahl';
            }
        }
        $rawDescription = $service->getAttribute('description');
        if ($rawDescription !== null && $rawDescription !== '') {
            $desc['description'] = $this->stringValue($rawDescription);
        }
        foreach ($exclude as $key) {
            unset($desc[$key]);
        }

        return implode('; ', $desc);
    }

    /**
     * Liefert die kurze Ortsangabe des Gottesdienstes.
     */
    public function locationText(Service $service): string
    {
        $specialLocation = $service->special_location;
        if (is_string($specialLocation) && $specialLocation !== '') {
            return $specialLocation;
        }

        return is_object($service->location) ? $this->stringValue($service->location->name) : '';
    }

    /**
     * Liefert die Ortsangabe mit Gemeinde.
     */
    public function locationTextWithCity(Service $service): string
    {
        $specialLocation = $service->special_location;
        if (is_string($specialLocation) && $specialLocation !== '') {
            return $specialLocation;
        }

        return is_object($service->location) ? $this->stringValue($service->location->fullName) : '';
    }

    /**
     * Liefert die formatierte Uhrzeit des Gottesdienstes.
     */
    public function timeText(
        Service $service,
        bool $uhr = true,
        string $separator = ':',
        bool $skipMinutes = false,
        bool $nbsp = false,
        bool $leadingZero = false,
    ): string {
        $date = $this->serviceDate($service);

        return $date->copy()->setTimezone('Europe/Berlin')
            ->format(($leadingZero ? 'H' : 'G').($skipMinutes ? '' : $separator.'i'))
            .($uhr ? ($nbsp ? '&nbsp;' : ' ').'Uhr' : '');
    }

    /**
     * Formatiert die Taufnamen mit optionaler Anzahl und Bezeichnung.
     */
    public function baptismsText(Service $service, bool $includeCount = false, bool $includeText = false): string
    {
        $baptisms = [];
        foreach ($service->baptisms as $baptism) {
            $baptisms[] = NameService::fromName($this->stringValue($baptism->candidate_name))->format(NameService::FIRST_LAST);
        }
        $baptismCount = $service->baptisms->count();

        return
            ($includeText ? ($baptismCount === 1 ? 'Taufe ' : 'Taufen ').'von ' : '')
            .($includeCount ? $baptismCount.' '.($baptismCount === 1 ? 'Taufe ' : 'Taufen ') : '')
            .implode('; ', $baptisms);
    }

    /**
     * Formatiert angehängte Trauungen.
     */
    public function weddingsText(Service $service): string
    {
        $weddings = [];
        foreach ($service->weddings as $wedding) {
            $spouse1 = NameService::fromName($this->stringValue($wedding->spouse1_name))->format(NameService::FIRST_LAST);
            $spouse2 = NameService::fromName($this->stringValue($wedding->spouse2_name))->format(NameService::FIRST_LAST);
            $weddings[] = 'Trauung von '.$spouse1
                .((bool) $wedding->spouse1_birth_name ? ' ('.$this->stringValue($wedding->spouse1_birth_name).')' : '')
                .' und '.$spouse2
                .((bool) $wedding->spouse2_birth_name ? ' ('.$this->stringValue($wedding->spouse2_birth_name).')' : '');
        }

        return implode('; ', $weddings);
    }

    /**
     * Formatiert angehängte Trauerfeiern unter Erhalt der Urnenbeisetzungs-Formulierung.
     */
    public function funeralsText(Service $service): string
    {
        $funerals = [];
        foreach ($service->funerals as $funeral) {
            $name = NameService::fromName($this->stringValue($funeral->buried_name))->format(NameService::FIRST_LAST);
            $funerals[] = $funeral->type === 'Urnenbeisetzung'
                ? 'Urnenbeisetzung von '.$name
                : 'Trauerfeier für '.$name;
        }

        return implode('; ', $funerals);
    }

    /**
     * Liefert das garantierte Gottesdienst-Datum.
     */
    private function serviceDate(Service $service): Carbon
    {
        $date = $service->date;
        if (! $date instanceof Carbon) {
            throw new LogicException('Der Gottesdienst hat kein Datum.');
        }

        return $date;
    }

    /**
     * Normalisiert einen skalaren Textwert.
     */
    private function stringValue(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if ($value instanceof \Stringable) {
            return $value->__toString();
        }

        return '';
    }
}
