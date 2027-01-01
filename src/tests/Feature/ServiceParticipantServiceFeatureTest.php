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

use App\Models\People\User;
use App\Models\Service;
use App\Services\ServiceParticipantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prüft die ausgelagerten Mitwirkenden- und Zuständigkeitsfunktionen.
 */
class ServiceParticipantServiceFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Prüft Gruppierung, Texte, Credits und die Modell-Delegation.
     */
    public function test_groups_texts_credits_and_delegation_preserve_behavior(): void
    {
        $service = Service::factory()->create(['title' => 'Gottesdienst']);
        $pastor = User::factory()->create(['first_name' => 'Erika', 'last_name' => 'Muster']);
        $organist = User::factory()->create(['first_name' => 'Otto', 'last_name' => 'Orgel']);
        $lector = User::factory()->create(['first_name' => 'Lea', 'last_name' => 'Lektor']);
        $service->participants()->attach($pastor->id, ['category' => 'P']);
        $service->participants()->attach($organist->id, ['category' => 'O']);
        $service->participants()->attach($lector->id, ['category' => 'Lektor:innen']);
        $service->refresh();

        $participants = app(ServiceParticipantService::class);

        self::assertSame([$pastor->id], $participants->participantsByCategory($service, 'P')->pluck('id')->all());
        self::assertSame('Muster', $participants->participantsText($service, 'P'));
        self::assertSame('Erika Muster', $participants->participantsText($service, 'P', true, true));
        self::assertTrue($participants->ministries($service)->has('Lektor:innen'));
        self::assertStringContainsString('Liturgie: Erika Muster', $participants->credits($service));
        self::assertStringContainsString('Lektor:innen: Lea Lektor', $participants->credits($service));
        self::assertSame('Gottesdienst P: Muster', $participants->titleTextWithParticipants($service, ['P']));
        self::assertSame($participants->participantsText($service, 'P'), $service->participantsText('P'));
        self::assertSame($participants->credits($service), $service->credits);
    }

    /**
     * Prüft Synchronisation und Predigtbedarf.
     */
    public function test_sync_and_predicant_check_are_delegated(): void
    {
        $service = Service::factory()->create(['need_predicant' => true]);
        $pastor = User::factory()->create();
        $organist = User::factory()->create();
        $participants = app(ServiceParticipantService::class);

        $participants->syncFromArray($service, ['P' => [$pastor->id => ['category' => 'P']]]);
        $service->refresh();
        self::assertSame(
            ['P' => [$pastor->id => ['category' => 'P']]],
            $participants->syncableParticipants($service),
        );

        $participants->syncByCategory($service, 'O', [$organist->id]);
        $service->refresh();
        self::assertSame([$organist->id], $service->organists()->pluck('users.id')->all());

        $participants->checkPredicantNeeded($service);
        $fresh = $service->fresh();
        self::assertNotNull($fresh);
        self::assertFalse($fresh->need_predicant);
    }
}
