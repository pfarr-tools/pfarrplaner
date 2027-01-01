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
use Illuminate\Support\Collection;

/**
 * Löst liturgische Informationen und Prediger:innen aus den Liturgieblöcken
 * eines Gottesdienstes auf.
 */
class ServiceLiturgyService
{
    /**
     * Liefert die liturgische Information für Datum oder alternatives Proprium.
     *
     * @return array<string, mixed>
     */
    public function liturgicalInfo(Service $service): array
    {
        if (! $service->isAlternateProprium) {
            $liturgyInfo = LiturgyService::getLiturgyInfoByDate($service->trueDate());
            /** @var array<string, mixed> $litInfo */
            $litInfo = is_array($liturgyInfo) ? ($liturgyInfo[0] ?? []) : [];
        } else {
            $litInfo = LiturgyService::getLiturgyByAltPropriumCode((string) $service->alt_proprium) ?? [];
        }

        return is_array($litInfo) ? $litInfo : [];
    }

    /**
     * Ermittelt die Empfänger:innen der im Gottesdienst enthaltenen Predigt.
     *
     * @return array<array-key, mixed>|Collection<array-key, mixed>
     */
    public function preachers(Service $service): array|Collection
    {
        $sermonItem = null;
        foreach ($service->liturgyBlocks as $block) {
            foreach ($block->items as $item) {
                if ($item->data_type == 'sermon') {
                    $sermonItem = $item;

                    continue;
                }
            }
            if ($sermonItem !== null) {
                continue;
            }
        }
        if ($sermonItem === null) {
            return collect();
        }

        return $sermonItem->recipients();
    }
}
