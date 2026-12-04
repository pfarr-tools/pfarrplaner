<?php

namespace App\Http\Controllers;

use App\Models\Ads\AdChannel;
use Illuminate\Http\Request;

/**
 * Handles CRUD requests for AdChannel records.
 *
 * @extends AbstractCRUDController<AdChannel>
 */
class AdChannelController extends AbstractCRUDController
{
    protected string $modelClass = AdChannel::class;

    /**
     * Füllt einen neuen Werbekanal mit der Gemeinde aus der Anfrage vor.
     *
     * Der Wert des Parameters city wird als city_id übernommen; ohne Parameter
     * bleibt das Feld leer.
     *
     * @param  Request  $request  Anfrage mit dem optionalen Parameter city.
     * @return array<string, mixed> Vorbelegte Felder des neuen Werbekanals.
     */
    protected function preFillNewModel(Request $request): array
    {
        $data = parent::preFillNewModel($request);
        $data['city_id'] = $request->input('city') ?? null;

        return $data;
    }
}
