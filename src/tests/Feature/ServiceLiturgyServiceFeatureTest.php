<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <christoph@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace Tests\Feature;

use App\Models\Liturgy\Block;
use App\Models\Liturgy\Item;
use App\Models\Service;
use App\Services\ServiceLiturgyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Prüft die ausgelagerte liturgische Auflösung des Gottesdienstmodells.
 */
class ServiceLiturgyServiceFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Prüft Prediger:innen-Auflösung aus Liturgieblöcken und Delegation.
     */
    public function test_preachers_are_resolved_from_liturgy_blocks(): void
    {
        $service = Service::factory()->create();
        $block = Block::create(['service_id' => $service->id, 'title' => 'Predigt', 'sortable' => 1]);
        Item::forceCreate([
            'liturgy_block_id' => $block->id,
            'title' => 'Predigt',
            'data_type' => 'sermon',
            'sortable' => 1,
            'serialized_data' => serialize(['responsible' => ['Test Prediger']]),
        ]);
        $service->refresh();
        $liturgy = app(ServiceLiturgyService::class);

        self::assertSame(['Test Prediger'], $liturgy->preachers($service));
        self::assertSame(['Test Prediger'], $service->preachers);
    }

    /**
     * Prüft die Auflösung alternativer Proprien aus dem Speicher.
     */
    public function test_liturgical_info_for_alternative_proprium_is_preserved(): void
    {
        Storage::fake();
        Storage::put('liturgy/lesejahr-2098.json', json_encode([
            'X' => ['Bezeichnung' => 'Testproprium', 'Tag' => 'Testtag'],
        ], JSON_THROW_ON_ERROR));
        $service = Service::factory()->create(['alt_proprium' => 'X-2098']);
        $liturgy = app(ServiceLiturgyService::class);

        self::assertSame(
            ['Bezeichnung' => 'Testproprium', 'Tag' => 'Testtag'],
            $liturgy->liturgicalInfo($service),
        );
        self::assertSame('Testproprium', $service->liturgicalInfo['Bezeichnung'] ?? null);
    }
}
