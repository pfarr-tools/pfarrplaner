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

use App\Attachments\AttachmentFactory;
use App\Contracts\Baptism\CreatesBaptisms;
use App\Liturgy\PronounSets\PronounSets;
use App\Models\Attachment;
use App\Models\People\User;
use App\Models\Rites\Baptism;
use App\Models\Service;
use App\Traits\HandlesAttachmentsTrait;
use Carbon\Carbon;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;

/**
 * Verwaltet Taufen über die generische CRUD-Basis.
 *
 * Bietet Anlage und Bearbeitung, verwaltet Anhänge und liefert die
 * Druckansichten; alle Endpunkte setzen eine Anmeldung voraus.
 *
 * @extends AbstractCRUDController<Baptism>
 */
class BaptismController extends AbstractCRUDController
{
    use HandlesAttachmentsTrait;

    protected string $modelClass = Baptism::class;

    /**
     * Erfordert einen angemeldeten Benutzer für alle Endpunkte.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return RedirectResponse Redirect to the new baptism editor.
     */
    public function create(Request $request)
    {
        if ($request->filled('service_id')) {
            Gate::authorize('update', Service::findOrFail($request->input('service_id')));
        } else {
            Gate::authorize('create', Baptism::class);
        }
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        /** @var array<string, mixed> $input */
        $input = $request->all();
        /** @var CreatesBaptisms $creator */
        $creator = app($this->module()->contract('create'));
        $baptism = $creator->create($user, $input);

        return redirect()->route('baptisms.edit', $baptism->id);
    }

    /**
     * @return RedirectResponse
     */
    public function add(Service $service)
    {
        Gate::authorize('update', $service);

        return redirect()->route('baptisms.create', ['service_id' => $service->id]);
    }

    /**
     * @param  int  $baptismFlag
     * @return mixed
     */
    protected function getBaptismalServices($baptismFlag = 1)
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);

        return Service::setEagerLoads([])
            ->with(['location', 'baptisms', 'weddings', 'funerals', 'participants'])
            ->where('baptism', '=', $baptismFlag)
            ->whereDoesntHave('funerals')
            ->inCities($user->cities)
            ->startingFrom(Carbon::now())
            ->ordered()
            ->get();
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  Baptism  $baptism
     * @return array<string, mixed>
     */
    protected function getResourcesForEditor(Request $request, $baptism = null): array
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $baptismalServicesQuery = Service::setEagerLoads([])
            ->with(['location', 'baptisms', 'weddings', 'funerals', 'participants'])
            ->where('baptism', '=', 1)
            ->inCities($user->cities)
            ->startingFrom(Carbon::now())
            ->ordered();
        if ($baptism !== null && $baptism->service_id !== null && $baptism->service_id !== 0) {
            $baptismalServicesQuery->orWhere('services.id', (int) $baptism->service_id);
        }
        $baptismalServices = $baptismalServicesQuery->get();

        $cities = $user->writableCities;
        $pronounSets = PronounSets::toArray();

        /** @var Collection<int, Service> $otherServices */
        $otherServices = $this->getBaptismalServices(0);

        $attachments = AttachmentFactory::getList('baptism');

        $services = [];
        foreach (
            [
                'Taufgottesdienste' => $baptismalServices,
                'Andere Gottesdienste' => $otherServices,
            ] as $category => $theseServices
        ) {
            foreach ($theseServices as $service) {
                $services[] = [
                    'id' => $service->id,
                    'name' => $service->dateTime->setTimeZone('Europe/Berlin')->format(
                        'd.m.Y, H:i'
                    ).' Uhr ('.$service->locationText().'), '
                        .($service->titleText() == 'GD' ? '' : $service->titleText(false).', ')
                        .$service->participantsText('P')
                        .(count($service->baptisms) > 0 ? ' [bisherige Taufen: '.count($service->baptisms).']' : ''),
                    'category' => $category,
                ];
            }
        }

        return compact('services', 'cities', 'pronounSets', 'attachments');
    }

    /**
     * @return Application|ResponseFactory|Response
     */
    public function appointmentIcal(
        Baptism $baptism
    ) {
        Gate::authorize('update', $baptism);
        $service = Service::find($baptism->service_id);
        $raw = View::make('baptisms.appointment.ical', compact('baptism', 'service'))->render();
        $raw = str_replace(
            "\r\n\r\n",
            "\r\n",
            str_replace('@@@@', "\r\n", str_replace("\n", "\r\n", str_replace("\r\n", '@@@@', $raw)))
        );

        return response($raw, 200)
            ->header('Cache-Control', 'must-revalidate, post-check=0, pre-check=0')
            ->header('Expires', '0')
            ->header('Content-Type', 'text/calendar')
            ->header('Content-Disposition', 'inline; filename=Taufgespraech-'.$baptism->id.'.ics');
    }

    /**
     * @return false|string
     */
    public function done(
        Baptism $baptism
    ) {
        Gate::authorize('update', $baptism);
        $baptism->done = true;
        $baptism->save();

        return json_encode(true);
    }

    /**
     * @return JsonResponse
     */
    public function attach(Request $request, Baptism $baptism)
    {
        Gate::authorize('update', $baptism);
        $this->handleAttachments($request, $baptism);
        $baptism->refresh();

        return response()->json($baptism->attachments);
    }

    /**
     * @return JsonResponse
     *
     * @throws \Exception
     */
    public function detach(
        Request $request,
        Baptism $baptism,
        Attachment $attachment
    ) {
        Gate::authorize('update', $baptism);
        $attachment = $baptism->attachments()->findOrFail($attachment->id);
        $file = $attachment->file;
        $baptism->attachments()->where('id', $attachment->id)->delete();
        Storage::delete($file);
        $attachment->delete();
        $baptism->refresh();

        return response()->json($baptism->attachments);
    }

    /**
     * Leitet nach Änderungen an Kasualien zum Riten-Reiter des Gottesdienstes.
     */
    protected function redirectAfterAction(string $verb, mixed $result = null, ?Model $model = null): string
    {
        $record = $result instanceof Baptism ? $result : ($model instanceof Baptism ? $model : null);
        if ($record !== null && $record->service !== null) {
            return $this->serviceRitesUrl($record->service);
        }

        return parent::redirectAfterAction($verb, $result, $model);
    }
}
