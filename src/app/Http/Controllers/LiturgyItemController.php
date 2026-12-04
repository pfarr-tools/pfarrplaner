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

use App\Models\Liturgy\Block;
use App\Models\Liturgy\Item;
use App\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Verwaltet die Elemente innerhalb eines liturgischen Blocks.
 *
 * Erzeugt, aktualisiert und löscht Elemente und führt beim Anlegen und
 * Ändern die typbezogenen Zusatzaktionen des Elements aus. Die Zugehörigkeit
 * von Block und Gottesdienst wird vor jedem Zugriff geprüft.
 */
class LiturgyItemController extends Controller
{
    /**
     * LiturgyItemController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * @return RedirectResponse
     */
    public function store(Request $request, Service $service, Block $block)
    {
        Gate::authorize('update', $service);
        abort_unless((int) $block->service_id === (int) $service->id, 404);
        $data = $this->validateRequest($request);
        $data['liturgy_block_id'] = $block->id;
        $data['sortable'] = count($block->items);

        $item = Item::create($data);
        if (isset($data['data'])) {
            /** @var array<string, mixed> $itemData */
            $itemData = $data['data'];
            $item->data = $itemData;
            $item->performTypeSpecificActionsOnCreate();
            $item->save();
        }

        return redirect()->route('liturgy.editor', ['service' => $service->slug, 'autoFocusBlock' => $block->id, 'autoFocusItem' => $item->id]);
    }

    /**
     * @return RedirectResponse
     */
    public function update(Request $request, Service $service, Block $block, Item $item)
    {
        Gate::authorize('update', $service);
        abort_unless((int) $block->service_id === (int) $service->id, 404);
        abort_unless((int) $item->liturgy_block_id === (int) $block->id, 404);
        $data = $this->validateRequest($request);
        $item->update($data);
        if ((bool) $data['data']) {
            /** @var array<string, mixed> $itemData */
            $itemData = $data['data'];
            $item->data = $itemData;
            $item->performTypeSpecificActionsOnUpdate();
            $item->save();
        }

        return redirect()->route('liturgy.editor', $service->slug);
    }

    /**
     * @return RedirectResponse
     */
    public function destroy(Request $request, Service $service, Block $block, Item $item)
    {
        Gate::authorize('update', $service);
        abort_unless((int) $block->service_id === (int) $service->id, 404);
        abort_unless((int) $item->liturgy_block_id === (int) $block->id, 404);
        $item->delete();

        return redirect()->route('liturgy.editor', $service->slug);
    }

    /**
     * Validate the request.
     *
     * @return array<string, mixed>
     */
    protected function validateRequest(Request $request): array
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validate(
            [
                'title' => 'required|string',
                'instructions' => 'nullable|string',
                'data_type' => 'required|string',
                'data' => 'nullable|array',
            ]
        );

        return $validated;
    }
}
