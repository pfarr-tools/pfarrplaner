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

namespace App\Models;

use App\Mail\AbstractServiceMailable;
use App\Models\People\User;
use App\Models\Places\City;
use App\Traits\HasCityScopes;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Class Subscription
 */
class Subscription extends Model
{
    use HasCityScopes;

    public const SUBSCRIBE_TIME_CHANGES = 4;

    public const SUBSCRIBE_ALL = 2;

    public const SUBSCRIBE_OWN = 1;

    public const SUBSCRIBE_NONE = 0;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'city_id',
        'subscription_type',
    ];

    /**
     * Queue subscription notifications for the given service.
     *
     * @param  Service  $service  Service the notification refers to.
     * @param  class-string<AbstractServiceMailable>  $mailClass  Mailable class used for the notification.
     * @param  array<string, mixed>  $data  Additional data passed to the mailable.
     * @param  Collection<array-key, mixed>|null  $additionalSubscribers  Extra subscribers to notify.
     * @param  bool  $isNew  True, if this is a newly created service
     * @param  list<int>  $excludedUserIds  Users notified through a separate message.
     */
    public static function send(Service $service, $mailClass, $data = [], $additionalSubscribers = null, $isNew = false, array $excludedUserIds = []): void
    {
        // do not send mail when nothing has changed.
        if (count($service->changed) == 0) {
            return;
        }

        $subscribers = User::subscribedTo($service, $isNew)->get();
        if ($excludedUserIds !== []) {
            $subscribers = $subscribers->reject(fn (User $subscriber): bool => in_array((int) $subscriber->id, $excludedUserIds, true))->values();
        }

        // add additional subscribers
        if (! is_null($additionalSubscribers)) {
            foreach ($additionalSubscribers as $subscriber) {
                if ($subscriber instanceof User && ! $subscribers->contains($subscriber)) {
                    $subscribers->push($subscriber);
                }
            }
        }

        $originatingUser = Auth::user() ?? throw new AuthenticationException;

        // queue messages
        foreach ($subscribers as $subscriber) {
            if (! (bool) config('app.dev')) {
                if ($subscriber->email !== null && $subscriber->email !== ''
                    && filter_var($subscriber->email, FILTER_VALIDATE_EMAIL) !== false) {
                    Log::debug('Sending ServiceUpdated to '.$subscriber->email);
                    Mail::to($subscriber)->queue(new $mailClass($subscriber, $service, $originatingUser, $data));
                } else {
                    Log::debug('User '.$subscriber->fullName().' has no valid email to send ServiceUpdated.');
                }
            } else {
                Log::debug('Sending ServiceUpdated to dev@toph.de instead of '.($subscriber->email ?? ''));
                $subscriber->email = 'dev@toph.de';
                Mail::to($subscriber)->queue(new $mailClass($subscriber, $service, $originatingUser, $data));
            }
        }
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function city()
    {
        return $this->belongsTo(City::class);
    }
}
