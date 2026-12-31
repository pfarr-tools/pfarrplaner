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

/**
 * Created by PhpStorm.
 * User: Christoph Fischer
 * Date: 29.10.2019
 * Time: 13:29
 */

namespace App\CalendarLinks;

use App\Calendar\Data\CalendarFeedData;
use App\Models\Calendar\CalendarEntry;
use App\Models\People\User;
use App\Services\CalendarFeedService;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Class AbstractCalendarLink
 */
class AbstractCalendarLink
{
    /**
     * @var string
     */
    protected $title = '';

    /**
     * @var string
     */
    protected $description = '';

    /**
     * @var array<string, mixed>
     */
    protected $data = [];

    /**
     * @var string
     */
    protected $viewName = 'ical';

    /** @var User */
    protected $user = null;

    /** @var string[] */
    protected $needs = [];

    /**
     * @return void
     */
    public function __construct()
    {
        $this->data['key'] = $this->getKey();
        if ((bool) ($x = request()->input('includeHidden', 0))) {
            $this->data['includeHidden'] = $x;
        }
        if (Auth::user() !== null) {
            $this->user = Auth::user();
            $this->data['token'] = Auth::user()->getToken();
            $this->data['user'] = Auth::user()->id;
        }
    }

    /**
     * Ermittelt den Schlüssel des Kalenderlinks aus dem Klassennamen.
     *
     * @return string Schlüssel ohne Namensraum und ohne Suffix "CalendarLink".
     */
    public function getKey(): string
    {
        return lcfirst(strtr(get_class($this), ['CalendarLink' => '', 'App\\s\\' => '', 'App\\CalendarLinks\\' => '']));
    }

    /**
     * Liefert den Anzeigetitel des Kalenderlinks.
     *
     * @return string Titel für die Auswahl in der Benutzeroberfläche.
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * Liefert die Beschreibung des Kalenderlinks.
     *
     * @return string Erläuterung des Inhalts und Zwecks des Kalenderlinks.
     */
    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * @return string
     */
    public function setupRoute()
    {
        return route('ical.setup', ['key' => $this->getKey(), 'includeHidden' => request()->input('includeHidden', 0)]);
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return $this->data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): void
    {
        $this->data = $data;
    }

    /**
     * @return Application|Factory|View
     */
    public function setupView()
    {
        $data = $this->setupData();
        $data['calendarLink'] = $this;

        /** @var view-string $viewName */
        $viewName = $this->getSetupViewName();

        return view($viewName, $data);
    }

    /**
     * @return array<string, mixed>
     */
    public function setupData()
    {
        return [];
    }

    /**
     * @return string
     */
    public function getSetupViewName()
    {
        return 'ical.'.$this->getKey().'.setup';
    }

    /**
     * @return string
     */
    public function getLink()
    {
        return route('ical.export', $this->data);
    }

    /**
     * @param  string  $s  Text to wrap.
     */
    public function wrap(string $s): string
    {
        return implode("\n ", str_split($s, 32));
    }

    /**
     * Convert line endings to CR+LF and remove empty lines
     */
    protected function normalizeLineEndings(string $s): string
    {
        $s = (string) preg_replace("/(^[\r\n]*|[\r\n]+)[\s\t]*[\r\n]+/", "\n", $s);
        $s = str_replace("\n", "\r\n", $s);

        return $s;
    }

    /**
     * Liefert die autorisierten Kalendereinträge für diesen Link.
     *
     * @return Collection<int, CalendarEntry>
     */
    public function getEntries(Request $request, User $user): Collection
    {
        return new Collection;
    }

    /**
     * Liefert das Legacy-UID-Schema für den Feed.
     */
    public function uidScheme(): string
    {
        return 'service';
    }

    /**
     * Erzeugt den fertigen Kalenderfeed inklusive ETag.
     */
    public function exportFeed(Request $request, User $user): CalendarFeedData
    {
        $this->setDataFromRequest($request);
        $this->setUser($user);
        $entries = $this->getEntries($request, $user);

        return app(CalendarFeedService::class)->renderLegacy($entries, $this->uidScheme());
    }

    /**
     * Liefert den iCalendar-Inhalt des Feeds.
     */
    public function export(Request $request, User $user): string
    {
        return $this->exportFeed($request, $user)->content;
    }

    /**
     * @return void
     */
    /**
     * @param  Request  $request  Current request.
     * @return void
     */
    public function setDataFromRequest(Request $request) {}

    /**
     * @param  User  $user  Authenticated user.
     */
    public function setUser(User $user): void
    {
        $this->user = $user;
        $this->data['user'] = $this->user->getKey();
        if (! is_string($this->data['token'] ?? null) || $this->data['token'] === '') {
            $this->data['token'] = $this->user->getToken();
        }
    }

    /**
     * @return mixed Render data consumed by the calendar link view.
     */
    public function getRenderData(Request $request, User $user)
    {
        return [];
    }

    /**
     * Convert into array for vue
     *
     * @return array<string, mixed>
     */
    public function toArray()
    {
        return [
            'id' => $this->getKey(),
            'name' => $this->getTitle(),
            'description' => $this->getDescription(),
            'needs' => $this->needs,
        ];
    }

    /**
     * @return string
     */
    public function filename()
    {
        return implode('-', [(string) $this->user->id, $this->getKey()]).'.ics';
    }
}
