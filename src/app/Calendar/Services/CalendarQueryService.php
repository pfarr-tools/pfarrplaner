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

namespace App\Calendar\Services;

use App\Calendar\Contracts\CalendarAccessEvaluator;
use App\Calendar\Data\CalendarAccessContext;
use App\Calendar\Data\CalendarQuery;
use App\Calendar\Enums\CalendarEntryStatus;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Models\Calendar\CalendarEntry;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Einheitliche, autorisierte Abfrageschicht für das Calendar Read Model.
 */
class CalendarQueryService
{
    /**
     * Injiziert den Autorisierungsservice für Kalenderabfragen.
     */
    public function __construct(private readonly CalendarAccessEvaluator $access) {}

    /**
     * Liefert sichtbare Kalendereinträge im angefragten Zeitraum.
     *
     * @param  int|null  $limit  Optionale Begrenzung der Ergebnismenge.
     * @param  int  $offset  Optionaler Offset für cursorbasierte Seiten.
     * @return Collection<int, CalendarEntry>
     */
    public function query(
        CalendarQuery $query,
        CalendarAccessContext $context,
        ?int $limit = null,
        int $offset = 0,
        bool $descending = false,
    ): Collection {
        $builder = CalendarEntry::query()
            ->with(['users.cities', 'cities', 'locations.city', 'tags']);
        if ($query->includeRecurring) {
            $builder->where(function (Builder $timeQuery) use ($query): void {
                $timeQuery->where(function (Builder $overlap) use ($query): void {
                    $overlap->where('starts_at', '<', $query->end)
                        ->where('ends_at', '>', $query->start);
                })->orWhere(function (Builder $recurring) use ($query): void {
                    $recurring->whereNotNull('metadata->rrule')
                        ->where('starts_at', '<', $query->end);
                });
            });
        } else {
            $builder->where('starts_at', '<', $query->end)
                ->where('ends_at', '>', $query->start);
        }

        $this->applyAccess($builder, $context);
        $this->applyFilters($builder, $query);
        if ($descending) {
            $builder->orderByDesc('starts_at')->orderByDesc('id');
        } else {
            $builder->orderBy('starts_at')->orderBy('id');
        }
        if ($offset > 0) {
            $builder->skip($offset);
        }
        if ($limit !== null) {
            $builder->take(max(0, $limit));
        }

        return $builder->get();
    }

    /**
     * Liefert einen einzelnen Eintrag nur zurück, wenn er im Kontext sichtbar ist.
     */
    public function findByUid(string $uid, CalendarAccessContext $context): ?CalendarEntry
    {
        $entry = CalendarEntry::query()
            ->with(['users.cities', 'cities', 'locations.city', 'tags'])
            ->where('uuid', $uid)
            ->first();
        if (! $entry instanceof CalendarEntry) {
            return null;
        }

        return $this->access->canView($entry, $context) ? $entry : null;
    }

    /**
     * Liefert sichtbare Einträge einer fachlichen Quelle für direkte ID-Zugriffe.
     *
     * @return Collection<int, CalendarEntry>
     */
    public function findBySource(string $sourceType, string $sourceId, CalendarAccessContext $context): Collection
    {
        $entries = CalendarEntry::query()
            ->with(['users.cities', 'cities', 'locations.city', 'tags'])
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();

        return $entries->filter(
            fn (CalendarEntry $entry): bool => $this->access->canView($entry, $context),
        )->values();
    }

    /**
     * Prüft die Sichtbarkeit eines konkreten Eintrags.
     */
    public function canView(CalendarEntry $entry, CalendarAccessContext $context): bool
    {
        return $this->access->canView($entry, $context);
    }

    /**
     * @param  Builder<CalendarEntry>  $builder  Abfrage.
     */
    private function applyAccess(Builder $builder, CalendarAccessContext $context): void
    {
        if ($context->isAdmin) {
            return;
        }
        $builder->where(function (Builder $accessQuery) use ($context): void {
            $accessQuery->where('visibility', CalendarEntryVisibility::PUBLIC->value);
            if ($context->authenticated) {
                $accessQuery->orWhere(function (Builder $internal) use ($context): void {
                    $internal->where('visibility', CalendarEntryVisibility::INTERNAL->value)
                        ->where(function (Builder $cityScope) use ($context): void {
                            $cityScope->whereDoesntHave('cities');
                            if ($context->cityIds !== []) {
                                $cityScope->orWhereHas(
                                    'cities',
                                    static function (Builder $city) use ($context): void {
                                        $city->whereIn('cities.id', $context->cityIds);
                                    },
                                );
                            }
                        });
                });
            }
            if ($context->userId !== null) {
                $accessQuery->orWhere(function (Builder $private) use ($context): void {
                    $private->whereIn('visibility', [
                        CalendarEntryVisibility::PRIVATE->value,
                        CalendarEntryVisibility::CONFIDENTIAL->value,
                    ])->whereHas(
                        'users',
                        static function (Builder $user) use ($context): void {
                            $user->where('users.id', $context->userId);
                        },
                    );
                });
            }
            if ($context->authenticated && $context->viewableAbsenceUserIds !== []) {
                $accessQuery->orWhere(function (Builder $absence) use ($context): void {
                    $absence->where('source_type', 'absence')
                        ->whereHas('users', static function (Builder $user) use ($context): void {
                            $user->whereIn('users.id', $context->viewableAbsenceUserIds)
                                ->where('calendar_entry_user.role', 'absent');
                        });
                });
            }
        });
    }

    /**
     * @param  Builder<CalendarEntry>  $builder  Abfrage.
     */
    private function applyFilters(Builder $builder, CalendarQuery $query): void
    {
        if ($query->types !== null) {
            $builder->whereIn('type', $query->types);
        }
        if ($query->sourceTypes !== null) {
            $builder->whereIn('source_type', $query->sourceTypes);
        }
        if ($query->statuses !== null) {
            $builder->whereIn('status', array_map(
                static fn (CalendarEntryStatus $status): string => $status->value,
                $query->statuses,
            ));
        }
        if ($query->visibilities !== null) {
            $builder->whereIn('visibility', array_map(
                static fn (CalendarEntryVisibility $visibility): string => $visibility->value,
                $query->visibilities,
            ));
        }
        if ($query->busy !== null) {
            $builder->where('busy', $query->busy);
        }
        if ($query->uid !== null) {
            $builder->where('uuid', $query->uid);
        }
        if ($query->cityIds !== null) {
            $cityIds = $query->cityIds;
            if ($cityIds === []) {
                $builder->whereRaw('1 = 0');
            } else {
                $builder->whereHas('cities', static function (Builder $city) use ($cityIds): void {
                    $city->whereIn('cities.id', $cityIds);
                });
            }
        }
        if ($query->locationIds !== null) {
            $locationIds = $query->locationIds;
            if ($locationIds === []) {
                $builder->whereRaw('1 = 0');
            } else {
                $builder->whereHas('locations', static function (Builder $location) use ($locationIds): void {
                    $location->whereIn('locations.id', $locationIds);
                });
            }
        }
        if ($query->sourceIds !== null) {
            $sourceIds = array_map(static fn (int|string $id): string => (string) $id, $query->sourceIds);
            if ($sourceIds === []) {
                $builder->whereRaw('1 = 0');
            } else {
                $builder->whereIn('source_id', $sourceIds);
            }
        }
        if ($query->organizationIds !== null) {
            $resolvedCityIds = Organization::query()
                ->whereIn('id', $query->organizationIds)
                ->whereNotNull('legacy_city_id')
                ->pluck('legacy_city_id')
                ->all();
            if ($resolvedCityIds === []) {
                $builder->whereRaw('1 = 0');
            } else {
                $builder->whereHas('cities', static function (Builder $city) use ($resolvedCityIds): void {
                    $city->whereIn('cities.id', $resolvedCityIds);
                });
            }
        }
        if ($query->tagIds !== null) {
            $builder->whereHas('tags', static function (Builder $tag) use ($query): void {
                $tag->whereIn('tags.id', $query->tagIds);
            });
        }
        if ($query->userIds !== null || $query->roles !== null) {
            $builder->whereHas('users', static function (Builder $user) use ($query): void {
                if ($query->userIds !== null) {
                    $user->whereIn('users.id', $query->userIds);
                }
                if ($query->roles !== null) {
                    $user->whereIn('calendar_entry_user.role', $query->roles);
                }
            });
        }
    }
}
