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

namespace App\Mail;

use App\Calendar\Data\CalendarQuery;
use App\Calendar\Services\CalendarAccessService;
use App\Calendar\Services\CalendarEventQueryService;
use App\Models\People\User;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Auth;

/** Mailable for regulatory reports. */
class RegulatoryReportMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** @var array<string, mixed> */
    protected $data = [];

    /** @var User|null */
    protected $user = null;

    /**
     * Create a new message instance.
     *
     * @param  array<string, mixed>  $data  Daten der Gottesdienstmeldung.
     * @param  User|null  $user  Absender der Meldung, standardmäßig der angemeldete Benutzer.
     * @return void
     */
    public function __construct($data, $user = null)
    {
        $this->data = $data;
        $this->user = $user ?? Auth::user();
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $rawServiceId = $this->data['service'] ?? null;
        $service = null;
        if (is_int($rawServiceId) || is_string($rawServiceId)) {
            $actor = $this->user instanceof User ? $this->user : null;
            $service = app(CalendarEventQueryService::class)->services(
                new CalendarQuery(
                    start: CarbonImmutable::parse('1900-01-01 00:00:00', 'UTC'),
                    end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
                    sourceTypes: ['service'],
                    sourceIds: [(string) $rawServiceId],
                ),
                app(CalendarAccessService::class)->forUser($actor),
                filter: static fn (Service $candidate): bool => $candidate->event_class === 'service',
                limit: 1,
            )->first();
        }
        if (! $service instanceof Service) {
            return $this;
        }
        $city = $service->city;
        $cityName = $city !== null ? $city->name : '';
        $sender = 'Evangelische Kirchengemeinde '.$cityName.'';
        $template = $this->data['template'] ?? '';
        $template = is_scalar($template) ? (string) $template : '';
        $text = strtr(
            $template,
            [
                '###GOTTESDIENST###' => implode(', ',
                    [
                        $service->date?->format('d.m.Y') ?? '',
                        $service->timeText(),
                        $cityName,
                        $service->locationText(),
                    ]
                ).($service->titleText() != 'GD' ? ', '.$service->titleText() : ''),
                '###TEILNEHMERZAHL###' => $this->data['number'],
                '###KIRCHENGEMEINDE###' => $sender,
            ]
        );

        $user = $this->user;

        $message = $this->from('noreply@pfarrplaner.de', $sender);
        if ($user !== null) {
            $message->replyTo($user);
        }

        return $message
            ->subject('Gottesdienstmeldung nach §1g Abs. 3 CoronaVO')
            ->markdown('reports.regulatory.mail', compact('text', 'user', 'sender'));
    }
}
