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

namespace App\Http\Controllers;

use App\Actions\AbstractAction;
use App\Architecture\ModuleRegistry;
use App\Documents\PDF;
use App\Models\Seating\Booking;
use App\Models\Service;
use App\Rules\SeatableFixed;
use App\Services\FileNameService;
use App\Support\Seating\BookingSeatAllocator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Handles CRUD requests for Booking records.
 *
 * @extends AbstractCRUDController<Booking>
 */
class BookingController extends AbstractCRUDController
{
    protected string $modelClass = Booking::class;

    /**
     * BookingController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Ermittelt den Gottesdienst, zu dem das Bearbeitungsformular gehört.
     *
     * Ist kein Buchungsmodell vorhanden, wird der Gottesdienst aus dem Parameter
     * service_id geladen; vorhandene Buchungen liefern ihren eigenen
     * Gottesdienst. Dessen Appends werden geleert, damit die Editor-Antwort
     * nicht unnötig wächst.
     *
     * @param  Request  $request  Anfrage mit dem optionalen Parameter service_id.
     * @param  Booking|null  $model  Zu bearbeitende Buchung oder null.
     * @return array<string, mixed> Daten mit dem Schlüssel service.
     */
    protected function getResourcesForEditor(Request $request, $model = null): array
    {
        /** @var Booking|null $model */
        $service = $model?->service;
        if ($service === null && $request->has('service_id')) {
            $service = Service::findOrFail($request->integer('service_id'));
        }
        if ($service !== null) {
            $service->setAppends([]);
        }

        return ['service' => $service];
    }

    /**
     * Liefert alle Buchungen eines Gottesdienstes als JSON.
     *
     * Der Zugriff setzt die Update-Berechtigung für den Gottesdienst
     * voraus; ohne Gottesdienst bricht die Anfrage mit HTTP 404 ab.
     *
     * @param  Request  $request  Aktuelle Anfrage.
     * @param  Service|null  $service  Gottesdienst, dessen Buchungen geladen werden.
     * @return JsonResponse Liste der Buchungen.
     */
    public function index(Request $request, ?Service $service = null)
    {
        abort_if($service === null, 404);
        Gate::authorize('update', $service);

        return response()->json($service->bookings()->get());
    }

    /**
     * @return Response
     */
    public function findSeat(Request $request, Service $service)
    {
        Gate::authorize('create', [Booking::class, $service]);
        $service->setAppends([]);
        $booking = app(ModuleRegistry::class)->newEmptyModel(Booking::class);
        $booking->setAttribute('service_id', $service->id);

        return Inertia::render('Service/Registrations/BookingEditor', compact('service', 'booking'));
    }

    /**
     * Finalize seating and export the seating list to PDF
     *
     * @return mixed
     */
    public function finalize(Service $service)
    {
        $result = $service->getSeatFinder()->finalList();
        $viewName = $service->getSeatFinder()->viewName;
        $view = match ($viewName) {
            'rowBased' => 'bookings.pdf.list.rowBased',
            'maxBased' => 'bookings.pdf.list.maxBased',
            default => abort(404),
        };

        $participants = [];
        foreach ($service->participants as $participant) {
            $participants[] = ($participant->first_name ?? '') !== '' ? ($participant->last_name ?? '').', '.($participant->first_name ?? '') : $participant->fullName(
            );
        }
        $participants = array_unique($participants);
        sort($participants);

        return PDF::fromView($view,
            array_merge($result, compact('service', 'participants')))
            ->download(FileNameService::make('Sitzplan', 'pdf', '50.0', $service->date, true));
    }

    /**
     * Pinning einer Buchung an einen festen Platz unter der Gottesdienstsperre.
     *
     * Die Platzprüfung und die Änderung der Buchung laufen in einer Transaktion,
     * damit ein anderer Vorgang den Platz nicht inzwischen vergeben kann.
     *
     * @param  Request  $request  Anfrage mit dem gewünschten festen Platz.
     * @param  Booking  $booking  Zu ändernde Buchung.
     * @return JsonResponse Aktualisierte Buchung.
     */
    protected function pin(Request $request, Booking $booking)
    {
        Gate::authorize('update', $booking);
        /** @var BookingSeatAllocator $allocator Sperrt den Gottesdienst für Prüfung und Änderung. */
        $allocator = app(BookingSeatAllocator::class);
        $updated = $allocator->forService($booking->service_id, function (Service $service) use ($request, $booking): Booking {
            /** @var array<string, mixed> $data Daten des Formulars unter der Sperre geprüft. */
            $data = $request->validate(['fixed_seat' => ['required', 'string', new SeatableFixed('booking_id')]]);
            /** @var Booking $freshBooking Aktueller Stand der Buchung unter der Sperre. */
            $freshBooking = $service->bookings()->whereKey($booking->getKey())->firstOrFail();
            $freshBooking->update($data);

            return $freshBooking;
        });

        return response()->json($updated);
    }

    /**
     * Löscht eine Buchung über die vertraglich zugehörige Delete-Action.
     *
     * Die Buchung wird aus Anfrage und Modell-ID ermittelt. Stellt die Action
     * keine delete-Methode bereit, endet die Anfrage mit HTTP 500.
     *
     * @param  Request  $request  Anfrage mit dem angemeldeten Benutzer.
     * @param  mixed  $modelId  ID der zu löschenden Buchung.
     * @return JsonResponse Leere JSON-Antwort.
     */
    public function destroy(Request $request, $modelId)
    {
        $model = $this->getSingleModel($request, $modelId);
        /** @var AbstractAction $deleter */
        $deleter = app($this->module()->contract('delete'));
        if (! method_exists($deleter, 'delete')) {
            abort(500);
        }
        $deleter->delete($request->user(), $model);

        return response()->json();
    }

    /**
     * Leitet zum Anmeldungs-Reiter des zugehörigen Gottesdienstes zurück.
     */
    protected function redirectAfterAction(string $verb, mixed $result = null, ?Model $model = null): string
    {
        $booking = $model instanceof Booking ? $model : ($result instanceof Booking ? $result : null);
        $slug = $booking?->service?->slug;

        return is_string($slug) && $slug !== ''
            ? route('service.edit', ['service' => $slug, 'tab' => 'registrations'])
            : parent::redirectAfterAction($verb, $result, $model);
    }
}
