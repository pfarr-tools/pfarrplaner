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

namespace App\Liturgy\Replacement;

use App\Calendar\Data\CalendarAccessContext;
use App\Calendar\Data\CalendarQuery;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Calendar\Services\CalendarEventQueryService;
use App\Models\Rites\Baptism;
use App\Models\Rites\Funeral;
use App\Models\Rites\Wedding;
use App\Models\Service;
use App\Tools\StringTool;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Ersetzt den Platzhalter für Kasualien durch die Abkündigungen von Taufen, Trauungen und Bestattungen.
 *
 * Die Daten stammen aus den Gottesdiensten der eigenen Stadt bis zum nächsten Sonntag.
 */
class KasualienReplacer extends AbstractReplacer
{
    protected $description = 'Setzt automatisch die abzukündigenden Kasualien (Beerdigungen, Taufen, Trauungen) ein.';

    /**
     * Erzeugt die Abkündigungen für Taufen, Trauungen und Bestattungen in getrennten Abschnitten.
     *
     * Jeder Abschnitt endet mit einem passenden liturgischen Gebet oder Bekenntnis.
     *
     * @return string Abkündigungstext mit Zeilenumbrüchen
     */
    protected function getReplacementText(): string
    {
        $service = $this->service;
        $date = $service->date;
        if ($date === null) {
            return '';
        }
        $lastWeek = Carbon::createFromTimeString($date->format('Y-m-d').' 0:00:00 last Sunday');
        $nextWeek = Carbon::createFromTimeString($date->format('Y-m-d').' 0:00:00 next Sunday');

        $cityId = $service->city?->getKey();
        /** @var Collection<int, Service> $candidateServices */
        $candidateServices = new Collection;
        if (is_int($cityId) || is_string($cityId)) {
            $candidateServices = app(CalendarEventQueryService::class)->services(
                new CalendarQuery(
                    start: CarbonImmutable::instance($date)->subYear()->startOfDay()->utc(),
                    end: CarbonImmutable::instance($nextWeek)->endOfDay()->addSecond()->utc(),
                    sourceTypes: ['service'],
                    cityIds: [$cityId],
                    visibilities: [CalendarEntryVisibility::PUBLIC],
                ),
                CalendarAccessContext::guest(),
                filter: static fn (Service $candidate): bool => $candidate->event_class === 'service',
                displayableAt: CarbonImmutable::instance($date),
            );
        }

        /** @var Collection<int, Funeral> $funerals */
        $funerals = new Collection;
        /** @var Collection<int, Wedding> $weddings */
        $weddings = new Collection;
        /** @var Collection<int, Baptism> $baptisms */
        $baptisms = new Collection;
        foreach ($candidateServices as $candidate) {
            foreach ($candidate->funerals as $funeral) {
                if ($funeral instanceof Funeral
                    && $funeral->announcement instanceof CarbonInterface
                    && $funeral->announcement->format('Y-m-d') === $date->format('Y-m-d')) {
                    $funeral->setRelation('service', $candidate);
                    $funerals->push($funeral);
                }
            }
            $candidateDate = $candidate->trueDate();
            if ($candidateDate->lt($date) || $candidateDate->gt($nextWeek)) {
                continue;
            }
            foreach ($candidate->weddings as $wedding) {
                if ($wedding instanceof Wedding) {
                    $wedding->setRelation('service', $candidate);
                    $weddings->push($wedding);
                }
            }
            foreach ($candidate->baptisms as $baptism) {
                if ($baptism instanceof Baptism) {
                    $baptism->setRelation('service', $candidate);
                    $baptisms->push($baptism);
                }
            }
        }

        $text = '';

        // Baptisms
        if (count($baptisms) > 0) {
            /** @var array<string, list<Baptism>> $baptismArray */
            $baptismArray = [];
            foreach ($baptisms as $baptism) {
                if ($baptism->service === null) {
                    continue;
                }
                $baptismArray[$baptism->service->trueDate()->format('YmdHis')][] = $baptism;
            }
            ksort($baptismArray);

            foreach ($baptismArray as $baptismGroup) {
                $baptism = $baptismGroup[0] ?? null;
                if (! $baptism instanceof Baptism || $baptism->service === null) {
                    continue;
                }
                if ($baptism->service->id != $service->id) {
                    $text .= $this->renderParagraph();
                    if ($baptism->service->trueDate() == $service->trueDate()) {
                        $text .= $this->renderParagraph('Im Gottesdienst heute '.$baptism->service->atText().' '.(count(
                            $baptismGroup
                        ) > 1 ? 'werden' : 'wird').' getauft:');
                    } else {
                        $text .= $this->renderParagraph('Im Gottesdienst am '.$baptism->service->trueDate()->format(
                            'd.m.Y'
                        ).' '.$baptism->service->atText().' '.(count(
                            $baptismGroup
                        ) > 1 ? 'werden' : 'wird').' getauft:');
                    }
                    foreach ($baptismGroup as $baptism) {
                        /** @var string $candidateName */
                        $candidateName = $baptism->candidate_name;
                        /** @var string $candidateAddress */
                        $candidateAddress = $baptism->candidate_address;
                        $text .= $this->renderParagraph($this->renderName($candidateName).', '.$candidateAddress);
                    }
                }
            }
            $text .= $this->renderParagraph();
            $text .= $this->renderParagraph("*Christus hat der Kirche den Auftrag gegeben:\nGehet hin und machet zu Jüngern alle Völker\nund taufet sie auf den Namen des Vaters und\ndes Sohnes und des Heiligen Geistes.");
        }

        // weddings
        if (count($weddings) > 0) {
            /** @var array<string, list<Wedding>> $weddingArray */
            $weddingArray = [];
            foreach ($weddings as $wedding) {
                if ($wedding->service === null) {
                    continue;
                }
                $weddingArray[$wedding->service->trueDate()->format('YmdHis')][] = $wedding;
            }
            ksort($weddingArray);

            foreach ($weddingArray as $weddingGroup) {
                $wedding = $weddingGroup[0] ?? null;
                if (! $wedding instanceof Wedding || $wedding->service === null) {
                    continue;
                }
                if ($wedding->service->id != $service->id) {
                    $text .= $this->renderParagraph();
                    if ($wedding->service->trueDate() == $service->trueDate()) {
                        $text .= $this->renderParagraph('Im Gottesdienst heute '.$wedding->service->atText(
                        ).' werden kirchlich getraut:');
                    } else {
                        $text .= $this->renderParagraph('Im Gottesdienst am '.$wedding->service->trueDate()->format(
                            'd.m.Y'
                        ).' '.$wedding->service->atText().' werden kirchlich getraut:');
                    }
                    foreach ($weddingGroup as $wedding) {
                        /** @var string $spouse1Name */
                        $spouse1Name = $wedding->spouse1_name;
                        /** @var string $spouse2Name */
                        $spouse2Name = $wedding->spouse2_name;
                        $text .= $this->renderParagraph($this->renderName($spouse1Name).' &amp; '.$this->renderName(
                            $spouse2Name));
                    }
                }
            }
            $text .= $this->renderParagraph();
            $text .= $this->renderParagraph("*Vater im Himmel,\nwir bitten für dieses Hochzeitspaar.\nBegleite sie auf ihrem gemeinsamen Weg.\nLass sie deine Liebe erfahren\nund stärke ihre Liebe zueinander\nin guten und in schweren Tagen.");
        }

        // funerals

        if (count($funerals) > 0) {
            /** @var array{past: list<Funeral>, future: list<Funeral>} $funeralArray */
            $funeralArray = ['past' => [], 'future' => []];
            foreach ($funerals as $funeral) {
                if ($funeral->service === null) {
                    continue;
                }
                $key = ($funeral->service->trueDate() < $service->trueDate()) ? 'past' : 'future';
                $funeralArray[$key][] = $funeral;
            }

            if (count($funeralArray['past']) > 0) {
                ksort($funeralArray['past']);
                $text .= $this->renderParagraph('Aus unserer Gemeinde '.StringTool::pluralString(
                    count($funeralArray['past']),
                    'ist',
                    'sind'
                ).' verstorben und '
                            .StringTool::pluralString(
                                count($funeralArray['past']),
                                'wurde',
                                'wurden'
                            ).' kirchlich bestattet:', );
                foreach ($funeralArray['past'] as $funeral) {
                    /** @var string $buriedName */
                    $buriedName = $funeral->buried_name;
                    /** @var string $buriedAddress */
                    $buriedAddress = $funeral->buried_address;
                    $text .= $this->renderParagraph($this->renderName($buriedName).', '.$buriedAddress
                                .((bool) $funeral->age ? ', '.$funeral->age.' Jahre' : '').'.');
                }
                if (count($funeralArray['future']) > 0) {
                    $text .= $this->renderParagraph();
                }
            }

            if (count($funeralArray['future']) > 0) {
                ksort($funeralArray['future']);
                $text .= $this->renderParagraph('Aus unserer Gemeinde '.StringTool::pluralString(
                    count($funeralArray['future']),
                    'ist',
                    'sind'
                ).' verstorben:');
                foreach ($funeralArray['future'] as $funeral) {
                    if ($funeral->service === null) {
                        continue;
                    }
                    $mode = $funeral->type ?? '';
                    if ($mode === 'Erdbestattung') {
                        $mode = 'Bestattung';
                    }
                    /** @var string $buriedName */
                    $buriedName = $funeral->buried_name;
                    /** @var string $buriedAddress */
                    $buriedAddress = $funeral->buried_address;
                    $text .= $this->renderParagraph($this->renderName($buriedName).', '
                                .$buriedAddress
                                .((bool) $funeral->age ? ', '.$funeral->age.' Jahre' : '')
                                .'. Die '.$mode.' findet am '.$funeral->service->trueDate()->isoFormat(
                                    'dddd, DD. MMMM'
                                )
                                .' um '.$funeral->service->timeText(true, '.')
                                .' '.$funeral->service->atText().' statt.');
                }
            }

            $text .= $this->renderParagraph();
            $text .= $this->renderParagraph(
                'Wir nehmen teil an der Trauer der Angehörigen und befehlen die Toten, die Trauernden und uns der Güte Gottes an.'
            );
            $text .= $this->renderParagraph();
            $text .= $this->renderParagraph('Wir bekennen gemeinsam:');
            $text .= $this->renderParagraph('Unser keiner lebt sich selber, und keiner stirbt sich selber.');
            $text .= $this->renderParagraph("Leben wir, so leben wir dem Herrn;\nsterben wir, so sterben wir dem Herrn.\nDarum: Wir leben oder sterben, so sind wir des Herrn.");
            $text .= $this->renderParagraph(
                "Denn dazu ist Christus gestorben und wieder lebendig geworden, dass er über Tote und Lebende Herr sei.\nAmen."
            );
        }

        return $text;
    }

    /**
     * @param  string  $s  Name to format.
     * @return string
     */
    protected function renderName(string $s)
    {
        if (strpos($s, ',') !== false) {
            $t = explode(',', $s);
            $s = trim($t[1]).' '.trim($t[0]);
        }

        return $s;
    }
}
