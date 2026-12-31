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

namespace App\Actions\Service;

use App\Models\Leave\Poolmaster;
use App\Models\People\User;

/**
 * HTTP-unabhängige Eingabedaten für die Aktualisierung eines Gottesdienstes.
 *
 * Die Attribute enthalten validierte Modellfelder. Beziehungsdaten sind als
 * optionale Listen modelliert: null bedeutet, dass der jeweilige Bereich nicht
 * Teil des Updates ist; eine leere Liste entfernt die Zuordnung bewusst.
 */
final readonly class UpdateServiceData
{
    /**
     * @param  array<string, mixed>  $attributes  Validierte Gottesdienstfelder.
     * @param  array<string, list<int|string>>|null  $participants  Mitwirkende nach Kategorie.
     * @param  array<int, array<string, mixed>>|null  $ministries  Zusätzliche Dienstanfragen.
     * @param  list<int|string>|null  $tags  Zu synchronisierende Tag-IDs.
     * @param  list<int|string>|null  $serviceGroups  Zu synchronisierende Gottesdienstgruppen.
     * @param  list<int|string>|null  $relatedCities  Zusätzliche Gemeinde-IDs.
     * @param  array<int|string, array{offset?: int|string|null, ad_text?: string|null}>|null  $adConfigs  Werbekonfigurationen.
     * @param  array{user: User, poolmaster: Poolmaster, available: bool}|null  $poolmasterAssignment  Vorvalidierte Poolmaster-Zuweisung.
     */
    public function __construct(
        public array $attributes = [],
        public ?array $participants = null,
        public ?array $ministries = null,
        public ?array $tags = null,
        public ?array $serviceGroups = null,
        public ?array $relatedCities = null,
        public ?array $adConfigs = null,
        public ?array $poolmasterAssignment = null,
    ) {}

    /**
     * Erzeugt die DTO aus Arrays für HTTP-Controller und API-Aufrufer.
     *
     * @param  array<string, mixed>  $attributes  Validierte Modellfelder.
     * @param  array<string, mixed>  $relations  Optionale Beziehungsdaten.
     */
    public static function fromArray(array $attributes, array $relations = []): self
    {
        $participants = null;
        if (isset($relations['participants']) && is_array($relations['participants'])) {
            $participants = [];
            foreach ($relations['participants'] as $category => $list) {
                if (! is_array($list)) {
                    continue;
                }
                $participants[(string) $category] = array_values(array_filter(
                    $list,
                    static fn (mixed $value): bool => is_int($value) || is_string($value),
                ));
            }
        }
        $ministries = null;
        if (isset($relations['ministries']) && is_array($relations['ministries'])) {
            $ministries = [];
            foreach ($relations['ministries'] as $ministry) {
                if (! is_array($ministry)) {
                    continue;
                }
                $normalized = [];
                if (isset($ministry['description']) && is_scalar($ministry['description'])) {
                    $normalized['description'] = (string) $ministry['description'];
                }
                if (isset($ministry['people']) && is_array($ministry['people'])) {
                    $normalized['people'] = array_values(array_filter(
                        $ministry['people'],
                        static fn (mixed $value): bool => is_int($value) || is_string($value),
                    ));
                }
                $ministries[] = $normalized;
            }
        }
        /** @var list<int|string>|null $tags */
        $tags = isset($relations['tags']) && is_array($relations['tags'])
            ? array_values($relations['tags']) : null;
        /** @var list<int|string>|null $serviceGroups */
        $serviceGroups = isset($relations['serviceGroups']) && is_array($relations['serviceGroups'])
            ? array_values($relations['serviceGroups']) : null;
        /** @var list<int|string>|null $relatedCities */
        $relatedCities = isset($relations['relatedCities']) && is_array($relations['relatedCities'])
            ? array_values($relations['relatedCities']) : null;
        /** @var array<int|string, array{offset?: int|string|null, ad_text?: string|null}>|null $adConfigs */
        $adConfigs = isset($relations['adConfigs']) && is_array($relations['adConfigs'])
            ? $relations['adConfigs'] : null;
        /** @var array{user: User, poolmaster: Poolmaster, available: bool}|null $poolmasterAssignment */
        $poolmasterAssignment = isset($relations['poolmasterAssignment']) && is_array($relations['poolmasterAssignment'])
            ? $relations['poolmasterAssignment'] : null;

        return new self(
            attributes: $attributes,
            participants: $participants,
            ministries: $ministries,
            tags: $tags,
            serviceGroups: $serviceGroups,
            relatedCities: $relatedCities,
            adConfigs: $adConfigs,
            poolmasterAssignment: $poolmasterAssignment,
        );
    }
}
