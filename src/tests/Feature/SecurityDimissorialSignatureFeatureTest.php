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
 */

namespace Tests\Feature;

use App\Http\Middleware\ForceDomain;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Rites\Baptism;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Verify that public dimissorial links require a valid signature and an eligible rite. */
final class SecurityDimissorialSignatureFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Prepare requests without domain enforcement or CSRF tokens.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ForceDomain::class);
        $this->withoutMiddleware(VerifyCsrfToken::class);
    }

    /**
     * A plain show link without a signature must be rejected.
     */
    public function test_show_without_signature_is_unauthorized(): void
    {
        $baptism = $this->createBaptism(true);

        $this->get(route('dimissorial.show', ['type' => 'taufe', 'id' => $baptism->id]))
            ->assertUnauthorized();
    }

    /**
     * A plain grant link without a signature must be rejected.
     */
    public function test_grant_without_signature_is_unauthorized(): void
    {
        $baptism = $this->createBaptism(true);

        $this->post(route('dimissorial.grant', ['type' => 'taufe', 'id' => $baptism->id]))
            ->assertUnauthorized();

        $refreshedBaptism = $baptism->fresh();
        $this->assertNotNull($refreshedBaptism);
        $this->assertNull($refreshedBaptism->dimissorial_received);
    }

    /**
     * A valid signature alone is not enough when no dimissorial is required.
     */
    public function test_signed_urls_are_forbidden_without_needs_dimissorial(): void
    {
        $baptism = $this->createBaptism(false);

        $this->get(URL::signedRoute('dimissorial.show', ['type' => 'taufe', 'id' => $baptism->id]))
            ->assertForbidden();

        $this->post(URL::signedRoute('dimissorial.grant', ['type' => 'taufe', 'id' => $baptism->id]))
            ->assertForbidden();

        $refreshedBaptism = $baptism->fresh();
        $this->assertNotNull($refreshedBaptism);
        $this->assertNull($refreshedBaptism->dimissorial_received);
    }

    /**
     * A validly signed link can show and grant a required dimissorial.
     */
    public function test_signed_urls_show_and_grant_a_required_dimissorial(): void
    {
        $baptism = $this->createBaptism(true);

        $this->get(URL::signedRoute('dimissorial.show', ['type' => 'taufe', 'id' => $baptism->id]))
            ->assertOk()
            ->assertSee('Dimissoriale erteilen');

        $this->post(URL::signedRoute('dimissorial.grant', ['type' => 'taufe', 'id' => $baptism->id]))
            ->assertOk()
            ->assertSee('Herzlichen Dank!');

        $refreshedBaptism = $baptism->fresh();
        $this->assertNotNull($refreshedBaptism);
        $this->assertNotNull($refreshedBaptism->dimissorial_received);
    }

    /**
     * A signed link for an unknown rite type must not resolve.
     */
    public function test_signed_urls_with_unknown_rite_type_are_not_found(): void
    {
        $baptism = $this->createBaptism(true);

        $this->get(URL::signedRoute('dimissorial.show', ['type' => 'unbekannt', 'id' => $baptism->id]))
            ->assertNotFound();

        $this->post(URL::signedRoute('dimissorial.grant', ['type' => 'unbekannt', 'id' => $baptism->id]))
            ->assertNotFound();
    }

    /**
     * Create a baptism fixture with an explicit dimissorial requirement.
     *
     * @param  bool  $needsDimissorial  Whether the baptism requires a dimissorial.
     * @return Baptism The persisted baptism fixture.
     */
    private function createBaptism(bool $needsDimissorial): Baptism
    {
        return Baptism::factory()->create([
            'needs_dimissorial' => $needsDimissorial ? 1 : 0,
        ]);
    }
}
