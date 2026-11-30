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

    protected function preFillNewModel(Request $request): array
    {
        $data = parent::preFillNewModel($request);
        $data['city_id'] = $request->input('city') ?? null;

        return $data;
    }
}
