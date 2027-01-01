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

use App\Models\People\User;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Kapselt Mitwirkende, Dienste und Zuständigkeiten eines Gottesdienstes.
 *
 * Die Methoden arbeiten ausschließlich mit validierten, HTTP-unabhängigen
 * Daten; die bisherigen Zugriffe auf dem Service-Modell delegieren kompatibel
 * an diesen Dienst.
 */
class ServiceParticipantService
{
    /**
     * Erzeugt den Dienst mit der Präsentationslogik für kombinierte Titel.
     */
    public function __construct(private readonly ServicePresentationService $presentation) {}

    /**
     * Formatiert die Namen der Mitwirkenden einer Kategorie.
     *
     * @param  bool  $fullName  Ob Vor- und Nachname ausgegeben werden.
     * @param  bool  $withTitle  Ob Titel ausgegeben werden.
     * @param  string  $glue  Trennzeichen zwischen Namen.
     */
    public function participantsText(
        Service $service,
        string $category,
        bool $fullName = false,
        bool $withTitle = true,
        string $glue = ', ',
    ): string {
        $names = [];
        foreach ($this->participantsByCategory($service, $category) as $participant) {
            $names[] = $fullName ? $participant->fullName($withTitle) : $participant->lastName($withTitle);
        }

        return implode($glue, $names);
    }

    /**
     * Liefert die Mitwirkenden einer Kategorie.
     *
     * @return Collection<int, User>
     */
    public function participantsByCategory(Service $service, string $category): Collection
    {
        switch ($category) {
            case 'P':
                return $service->pastors;
            case 'O':
                return $service->organists;
            case 'M':
                return $service->sacristans;
            case 'A':
                return $service->otherParticipants;
            default:
                /** @var Collection<int, User> $ministries */
                $ministries = $this->ministries($service)[$category] ?? collect([]);

                return $ministries;
        }
    }

    /**
     * Gruppiert zusätzliche Dienste nach ihrer Pivot-Kategorie.
     *
     * @return Collection<int|string, Collection<int, User>>
     */
    public function ministries(Service $service): Collection
    {
        return $service->participantsWithMinistry->toBase()->groupBy('pivot.category');
    }

    /**
     * Erstellt die Mitwirkenden-Credits für Ausgaben und Exporte.
     */
    public function credits(Service $service): string
    {
        $credits = [];
        $liturgy = $this->participantsText($service, 'P', true, true);
        if ($liturgy !== '') {
            $credits['Liturgie'] = 'Liturgie: '.$liturgy;
        }
        $organ = $this->participantsText($service, 'O', true, true);
        if ($organ !== '') {
            $credits['Orgel'] = 'Orgel: '.$organ;
        }
        foreach ($this->ministries($service) as $ministry => $people) {
            $text = $this->participantsText($service, (string) $ministry, true, true);
            if ($text !== '') {
                $credits[$ministry] = $ministry.': '.$text;
            }
        }
        $sacristan = $this->participantsText($service, 'M', true, true);
        if ($sacristan !== '') {
            $label = config('labels.sacristan');
            $credits[is_scalar($label) ? (string) $label : ''] = 'Mesnerdienst: '.$sacristan;
        }
        $separator = mb_convert_encoding(' '.chr(183).' ', 'UTF-8', 'ISO-8859-1');

        return implode($separator, $credits);
    }

    /**
     * Kombiniert den Gottesdiensttitel mit den angegebenen Mitwirkenden-Kategorien.
     *
     * @param  array<int|string, string>  $categories  Kategorien der Mitwirkenden.
     */
    public function titleTextWithParticipants(Service $service, array $categories = ['P', 'O', 'M']): string
    {
        $participants = [];
        foreach ($categories as $category) {
            $participants[] = $category.': '.$this->participantsText($service, $category);
        }

        return trim($this->presentation->titleText($service).' '.implode(' ', $participants));
    }

    /**
     * Synchronisiert Mitwirkende und Dienstanfragen aus einem Request.
     *
     * @return array<string, mixed>|null Synchronisierte Mitwirkende oder null ohne Teilnehmerdaten.
     */
    public function associateFromRequest(Service $service, Request $request): ?array
    {
        if (! $request->has('participants')) {
            return null;
        }
        /** @var array<string, array<int, int|string>> $participants */
        $participants = is_array($request->input('participants')) ? $request->input('participants') : [];
        /** @var array<int, array{people?: array<int, int|string>, description?: string}> $ministries */
        $ministries = is_array($request->input('ministries')) ? $request->input('ministries') : [];

        return $this->associateFromInput($service, $participants, $ministries);
    }

    /**
     * Synchronisiert Mitwirkende und Dienstanfragen aus validierten, HTTP-unabhängigen Daten.
     *
     * @param  array<string, array<int, int|string>>  $requestParticipants  Mitwirkende nach Kategorie.
     * @param  array<int, array<string, mixed>>  $ministries  Zusätzliche Dienste.
     * @return array<string, mixed> Synchronisierte Mitwirkende.
     */
    public function associateFromInput(Service $service, array $requestParticipants, array $ministries = []): array
    {
        $participants = [];
        foreach ($requestParticipants as $category => $participantList) {
            foreach ($participantList as $participant) {
                if ($participant !== 0 && $participant !== '0' && $participant !== '') {
                    $resolved = User::createIfNotExists($participant);
                    $participants[(string) $category][$resolved]['category'] = (string) $category;
                }
            }
        }

        foreach ($ministries as $ministry) {
            if (! isset($ministry['people']) || ! is_array($ministry['people'])) {
                continue;
            }
            $description = isset($ministry['description']) && is_scalar($ministry['description'])
                ? (string) $ministry['description'] : '';
            foreach ($ministry['people'] as $participant) {
                if ((is_int($participant) || is_string($participant))
                    && $participant !== 0 && $participant !== '0' && $participant !== '') {
                    $resolved = User::createIfNotExists($participant);
                    $participants[$description][$resolved]['category'] = $description;
                }
            }
        }

        return $this->syncFromArray($service, $participants);
    }

    /**
     * Ersetzt die Mitwirkenden des Gottesdienstes durch die übergebene Zuordnung.
     *
     * @param  array<string, mixed>  $participants  Mitwirkende nach Kategorie.
     * @return array<string, mixed>
     */
    public function syncFromArray(Service $service, array $participants): array
    {
        $service->participants()->sync([]);
        if (count($participants) > 0) {
            foreach ($participants as $category => $participant) {
                if ($category !== '') {
                    $service->participants()->attach($participant);
                }
            }
        }

        return $participants;
    }

    /**
     * Synchronisiert die Mitwirkenden einer einzelnen Kategorie.
     *
     * @param  array<int, int|string>  $participantIds  Personen-IDs.
     * @return array<string, mixed>
     */
    public function syncByCategory(Service $service, string $category, array $participantIds): array
    {
        $participants = [];
        foreach ($participantIds as $participantId) {
            $participants[$participantId] = ['category' => $category];
        }
        switch ($category) {
            case 'P':
                return $service->pastors()->sync($participants);
            case 'O':
                return $service->organists()->sync($participants);
            case 'M':
                return $service->sacristans()->sync($participants);
            case 'A':
                return $service->otherParticipants()->sync($participants);
        }

        return [];
    }

    /**
     * Liefert die Mitwirkenden gruppiert für die Kalender- und Serien-Synchronisation.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function syncableParticipants(Service $service): array
    {
        $data = [];
        foreach ($service->participants as $participant) {
            $category = $participant->pivot->category;
            if (! is_string($category)) {
                continue;
            }
            $data[$category][$participant->id]['category'] = $category;
        }

        return $data;
    }

    /**
     * Entfernt die Predigtanforderung, sobald mindestens eine Pfarrperson zugewiesen ist.
     */
    public function checkPredicantNeeded(Service $service): void
    {
        if (count($service->pastors) > 0) {
            $service->need_predicant = false;
            $service->save();
        }
    }
}
