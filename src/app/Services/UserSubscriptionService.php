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
use App\Models\Places\City;
use App\Models\Service;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kapselt die Benachrichtigungsabonnements eines Benutzers je Gemeinde.
 */
class UserSubscriptionService
{
    /**
     * Liefert die Abonnementbeziehung eines Benutzers.
     *
     * @return HasMany<Subscription, User>
     */
    public function relation(User $user): HasMany
    {
        return $user->hasMany(Subscription::class);
    }

    /**
     * Schränkt eine Benutzerabfrage auf Empfänger:innen eines Gottesdienstes ein.
     *
     * @template TModel of User
     *
     * @param  Builder<TModel>  $query  Benutzerabfrage.
     * @return Builder<TModel>
     */
    public function applySubscribedToScope(Builder $query, Service $service, bool $isNew = false): Builder
    {
        $participantIds = $service->participants->pluck('id');
        $query->whereHas(
            'subscriptions',
            function (Builder $query) use ($service): void {
                $query->where('city_id', $service->city_id);
                $query->where('subscription_type', Subscription::SUBSCRIBE_ALL);
            },
        )->orWhere(
            function (Builder $query) use ($service, $participantIds): void {
                $query->whereIn('id', $participantIds);
                $query->whereHas(
                    'subscriptions',
                    function (Builder $query) use ($service): void {
                        $query->where('city_id', $service->city_id);
                        $query->where('subscription_type', Subscription::SUBSCRIBE_OWN);
                    },
                );
            },
        );

        $changed = $service->changed;
        if ($isNew || isset($changed['time']) || isset($changed['timeText']) || isset($changed['date'])) {
            $query->orWhereHas(
                'subscriptions',
                function (Builder $query) use ($service): void {
                    $query->where('city_id', $service->city_id);
                    $query->where('subscription_type', Subscription::SUBSCRIBE_TIME_CHANGES);
                },
            );
        }

        return $query;
    }

    /**
     * Liefert das Abonnement für eine Gemeinde oder legt den Standard an.
     */
    public function for(User $user, City|int|string $city): Subscription
    {
        $cityId = $city instanceof City ? $city->getKey() : $city;
        $subscription = $this->relation($user)->where('city_id', $cityId)->first();
        if ($subscription instanceof Subscription) {
            return $subscription;
        }

        return $this->relation($user)->create([
            'city_id' => $cityId,
            'subscription_type' => Subscription::SUBSCRIBE_OWN,
        ]);
    }

    /**
     * Liefert den Abonnementstyp für eine Gemeinde.
     */
    public function typeFor(User $user, City|int|string $city): int
    {
        $type = $this->for($user, $city)->subscription_type;

        return is_numeric($type) ? (int) $type : Subscription::SUBSCRIBE_NONE;
    }

    /**
     * Setzt das Abonnement für eine Gemeinde idempotent.
     */
    public function set(User $user, City|int|string $city, int $type): Subscription
    {
        $subscription = $this->for($user, $city);
        $subscription->subscription_type = $type;
        $subscription->save();

        return $subscription;
    }

    /**
     * Übernimmt eine Zuordnung von Gemeinde-IDs zu Abonnementstypen.
     *
     * @param  array<int|string, mixed>  $subscriptions  Abonnements nach Gemeinde-ID.
     */
    public function setMany(User $user, array $subscriptions): void
    {
        foreach ($subscriptions as $cityId => $type) {
            if (! is_numeric($cityId) || ! is_numeric($type)) {
                continue;
            }
            $this->set($user, (int) $cityId, (int) $type);
        }
    }
}
