<?php

namespace Tests\Feature;

use App\Models\Leave\Absence;
use App\Models\Leave\Pool;
use App\Models\Leave\Poolmaster;
use App\Models\Leave\Replacement;
use App\Models\People\User;
use App\Models\Places\City;
use App\Services\BestatterAbsenceExportService;
use App\Services\RoleService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class BestatterAbsenceExportFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** A selected pool export is a structurally valid PDF with released contacts and no private data. */
    public function test_authorized_pool_export_is_a_valid_pdf_with_released_contacts_only(): void
    {
        $city = City::factory()->create(['name' => 'Beispielstadt']);
        $pool = Pool::factory()->create(['name' => 'Bestattungspool']);
        $pool->cities()->attach($city);

        $exporter = User::factory()->create(['manage_absences' => true]);
        $exporter->assignRole(RoleService::ROLE_PASTOR);
        $exporter->cities()->attach($city, ['permission' => 'r']);
        $exporter->visiblePools()->attach($pool);

        $pastor = User::factory()->create([
            'first_name' => 'Mara',
            'last_name' => 'Beispiel',
            'office' => 'Pfarramt Beispielstadt',
            'phone' => '07123 12345',
            'email' => 'mara@example.test',
        ]);
        $pastor->assignRole(RoleService::ROLE_PASTOR);
        $pastor->homeCities()->attach($city);
        $pastor->pools()->attach($pool);

        $from = now()->addDays(2)->startOfDay();
        $to = now()->addDays(4)->startOfDay();
        $approvedAbsence = Absence::factory()->create([
            'user_id' => $pastor->id,
            'from' => $from,
            'to' => $to,
            'reason' => 'INTERNAL_REASON_MUST_NOT_BE_EXPORTED',
            'workflow_status' => Absence::STATUS_APPROVED,
        ]);
        $replacement = Replacement::factory()->create([
            'absence_id' => $approvedAbsence->id,
            'from' => $from,
            'to' => $to,
        ]);
        $substitute = User::factory()->create([
            'first_name' => 'Lena',
            'last_name' => 'Vertretung',
            'phone' => '07123 67890',
            'email' => 'lena@example.test',
        ]);
        $replacement->users()->attach($substitute);

        $fixedContactPool = Pool::factory()->create([
            'contact' => 'Zentrale Kontaktstelle',
            'office' => 'Dekanatsbüro',
            'phone' => '07123 98765',
            'email' => 'kontakt@example.test',
        ]);
        Replacement::factory()->create([
            'absence_id' => $approvedAbsence->id,
            'from' => $from->copy()->addDay(),
            'to' => $from->copy()->addDay(),
            'pool_id' => $fixedContactPool->id,
        ]);
        $poolmasterPool = Pool::factory()->create(['name' => 'Dienstpool']);
        $poolmaster = User::factory()->create([
            'first_name' => 'Paul',
            'last_name' => 'Poolmaster',
            'email' => 'poolmaster@example.test',
        ]);
        Poolmaster::factory()->create([
            'pool_id' => $poolmasterPool->id,
            'user_id' => $poolmaster->id,
            'start' => $from->copy()->subDay()->toDateString(),
            'end' => $to->copy()->addDay()->toDateString(),
        ]);
        Replacement::factory()->create([
            'absence_id' => $approvedAbsence->id,
            'from' => $from->copy()->addDays(2),
            'to' => $from->copy()->addDays(2),
            'pool_id' => $poolmasterPool->id,
        ]);

        Absence::factory()->create([
            'user_id' => $pastor->id,
            'from' => now()->addDays(5),
            'to' => now()->addDays(6),
            'reason' => 'INTERNAL_PENDING_REQUEST',
            'workflow_status' => Absence::STATUS_NEW,
        ]);

        $response = $this->actingAs($exporter)->get(route('absences.export', [
            'scope' => 'pool:'.$pool->id,
            'from' => now()->toDateString(),
            'to' => now()->addWeeks(4)->toDateString(),
        ]));

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);
        $pdfPath = $response->baseResponse->getFile()->getPathname();
        $qpdf = new Process(['qpdf', '--check', $pdfPath]);
        $qpdf->run();

        $this->assertSame(0, $qpdf->getExitCode(), $qpdf->getErrorOutput());

        $this->actingAs($exporter)
            ->get(route('absences.export', [
                'scope' => 'city:'.$city->id,
                'from' => now()->toDateString(),
                'to' => now()->addWeeks(4)->toDateString(),
            ]))
            ->assertOk();

        $this->actingAs($exporter)
            ->get(route('absences.export', [
                'scope' => 'pool:'.$pool->id,
                'from' => now()->toDateString(),
                'to' => now()->addDays(367)->toDateString(),
            ]))
            ->assertUnprocessable();

        $exportSections = app(BestatterAbsenceExportService::class)->build(
            new Collection([$city->load('pastors')]),
            new Collection([$approvedAbsence->load('replacements.users')]),
            [$pastor->id],
            Carbon::parse(now()->toDateString()),
            Carbon::parse(now()->addWeeks(4)->toDateString()),
        );
        $exportedPerson = $exportSections[0]['people'][0];
        $this->assertSame('Mara Beispiel', $exportedPerson['name']);
        $this->assertSame('mara@example.test', $exportedPerson['email']);
        $this->assertSame('Lena Vertretung', $exportedPerson['segments'][0]['contacts'][0]['name']);
        $this->assertSame('lena@example.test', $exportedPerson['segments'][0]['contacts'][0]['email']);
        $allContacts = array_merge(...array_map(
            static fn (array $segment): array => $segment['contacts'],
            $exportedPerson['segments'],
        ));
        $this->assertContains('kontakt@example.test', array_column($allContacts, 'email'));
        $this->assertContains('Dekanatsbüro', array_column($allContacts, 'office'));
        $this->assertContains('poolmaster@example.test', array_column($allContacts, 'email'));
    }

    /** A direct request cannot export a pool outside the user's visible scopes. */
    public function test_export_rejects_a_pool_the_user_cannot_select(): void
    {
        $user = User::factory()->create(['manage_absences' => true]);
        $pool = Pool::factory()->create();

        $this->actingAs($user)
            ->get(route('absences.export', [
                'scope' => 'pool:'.$pool->id,
                'from' => now()->toDateString(),
                'to' => now()->addWeeks(4)->toDateString(),
            ]))
            ->assertForbidden();
    }
}
