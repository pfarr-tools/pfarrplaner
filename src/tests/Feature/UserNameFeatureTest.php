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

use App\Http\Resources\UserResource;
use App\Models\People\User;
use App\Services\NameService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserNameFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** Build a name service from a user's first and last name. */
    public function test_name_service_from_user_uses_first_and_last_name(): void
    {
        $user = User::factory()->make(['first_name' => 'Anna', 'last_name' => 'Müller', 'title' => '']);
        $ns = NameService::fromUser($user);
        $this->assertSame('Anna', $ns->getFirstName());
        $this->assertSame('Müller', $ns->getLastName());
    }

    /** Null name components become empty strings when reading a user. */
    public function test_name_service_from_user_handles_null_names(): void
    {
        $user = User::factory()->make(['first_name' => null, 'last_name' => 'Admin', 'title' => null]);
        $ns = NameService::fromUser($user);
        $this->assertSame('', $ns->getFirstName());
        $this->assertSame('Admin', $ns->getLastName());
    }

    /** A user's title is kept and included in the formatted title-first name. */
    public function test_name_service_from_user_includes_title(): void
    {
        $user = User::factory()->make(['first_name' => 'Paul', 'last_name' => 'Fischer', 'title' => 'Dr.']);
        $ns = NameService::fromUser($user);
        $this->assertSame('Dr.', $ns->getTitle());
        $this->assertSame('Dr. Paul Fischer', $ns->format(NameService::TITLE_FIRST_LAST));
    }

    /**
     * Retain a literal zero when parsing non-empty name components.
     */
    #[DataProvider('namesWithZeroComponents')]
    public function test_from_name_keeps_zero_components(string $input, string $firstName, string $lastName): void
    {
        $name = NameService::fromName($input);

        $this->assertSame($firstName, $name->getFirstName());
        $this->assertSame($lastName, $name->getLastName());
    }

    /**
     * Cover the single-token, space-separated, and comma-separated name formats.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function namesWithZeroComponents(): array
    {
        return [
            'single token' => ['0', '', '0'],
            'space separated' => ['Anna 0', 'Anna', '0'],
            'comma separated' => ['Beispiel, 0', '0', 'Beispiel'],
        ];
    }

    /**
     * Keep an explicitly provided zero title in all supported name formats.
     */
    public function test_from_name_keeps_an_explicit_zero_title(): void
    {
        foreach (['Beispiel', 'Anna Beispiel', 'Beispiel, Anna'] as $input) {
            $this->assertSame('0', NameService::fromName($input, '0')->getTitle(), $input);
        }
    }

    /** The default full name joins first and last name with a single space. */
    public function test_full_name_returns_trimmed_first_last(): void
    {
        $user = User::factory()->make(['first_name' => 'Maria', 'last_name' => 'Schmidt']);
        $this->assertSame('Maria Schmidt', $user->fullName());
    }

    /** Requesting the full name with a title puts the title first. */
    public function test_full_name_with_title_returns_title_first_last(): void
    {
        $user = User::factory()->make(['first_name' => 'Hans', 'last_name' => 'Weber', 'title' => 'Pfarrer']);
        $this->assertSame('Pfarrer Hans Weber', $user->fullName(true));
    }

    /** A missing first name does not leave a leading space in the full name. */
    public function test_full_name_with_only_last_name(): void
    {
        $user = User::factory()->make(['first_name' => null, 'last_name' => 'Admin']);
        $this->assertSame('Admin', $user->fullName());
    }

    /** The API resource exposes the computed full name as the name field. */
    public function test_user_resource_name_field_uses_full_name(): void
    {
        $user = User::factory()->create(['first_name' => 'Lena', 'last_name' => 'Bauer']);
        $resource = (new UserResource($user))->resolve();
        $this->assertSame('Lena Bauer', $resource['name']);
    }

    /** Creating a user from a two-part name splits it into first and last name. */
    public function test_create_if_not_exists_does_not_set_name(): void
    {
        $id = User::createIfNotExists('Max Mustermann');
        $user = User::find($id);
        $this->assertNotNull($user);
        $this->assertSame('Max', $user->first_name);
        $this->assertSame('Mustermann', $user->last_name);
    }

    /** A single-token name is stored as the last name with an empty first name. */
    public function test_create_if_not_exists_single_word_goes_to_last_name(): void
    {
        $id = User::createIfNotExists('Mustermann');
        $user = User::find($id);
        $this->assertNotNull($user);
        $this->assertSame('Mustermann', $user->last_name);
        $this->assertSame('', $user->first_name);
    }

    /** A leading title is separated from the first and last name on creation. */
    public function test_create_if_not_exists_title_first_last(): void
    {
        $id = User::createIfNotExists('Dr. Eva Lehmann');
        $user = User::find($id);
        $this->assertNotNull($user);
        $this->assertSame('Dr.', $user->title);
        $this->assertSame('Eva', $user->first_name);
        $this->assertSame('Lehmann', $user->last_name);
    }

    /** An exact first-and-last-name match is identified as the existing user. */
    public function test_identify_person_finds_existing_user_by_exact_name(): void
    {
        $user = User::factory()->create(['first_name' => 'Eva', 'last_name' => 'Lehmann']);

        $result = NameService::identifyPerson('Eva Lehmann');

        /** @var User $identifiedUser */
        $identifiedUser = $result['user'];
        $this->assertSame(NameService::IDENTIFIED_USER, $result['status']);
        $this->assertSame($user->id, $identifiedUser->id);
    }

    /** A surname-first spelling with a title still matches the existing user. */
    public function test_identify_person_finds_existing_user_by_comma_name_with_title(): void
    {
        $user = User::factory()->create(['first_name' => 'Eva', 'last_name' => 'Lehmann', 'title' => 'Dr.']);

        $result = NameService::identifyPerson('Lehmann, Dr. Eva');

        /** @var User $identifiedUser */
        $identifiedUser = $result['user'];
        $this->assertSame(NameService::IDENTIFIED_USER, $result['status']);
        $this->assertSame($user->id, $identifiedUser->id);
    }

    /** An unknown two-part name becomes a name result without a user. */
    public function test_identify_person_falls_back_to_name_pair_for_unknown_person(): void
    {
        $result = NameService::identifyPerson('Petra Beispiel');

        $this->assertSame(NameService::IDENTIFIED_NAME, $result['status']);
        $this->assertSame('Petra', $result['first_name']);
        $this->assertSame('Beispiel', $result['last_name']);
        $this->assertNull($result['user']);
    }

    /** Ambiguous duplicate users fall back to the parsed name pair. */
    public function test_identify_person_falls_back_to_name_pair_for_duplicate_users(): void
    {
        User::factory()->create(['first_name' => 'Max', 'last_name' => 'Mustermann']);
        User::factory()->create(['first_name' => 'Max', 'last_name' => 'Mustermann']);

        $result = NameService::identifyPerson('Max Mustermann');

        $this->assertSame(NameService::IDENTIFIED_NAME, $result['status']);
        $this->assertSame('Max', $result['first_name']);
        $this->assertSame('Mustermann', $result['last_name']);
        $this->assertNull($result['user']);
    }

    /** A single-token entry without a matching user remains unidentified. */
    public function test_identify_person_marks_single_word_as_unidentified(): void
    {
        $result = NameService::identifyPerson('Küsterdienst');

        $this->assertSame(NameService::UNIDENTIFIED, $result['status']);
        $this->assertSame('', $result['first_name']);
        $this->assertSame('', $result['last_name']);
        $this->assertNull($result['user']);
    }

    /** Bulk identification separates identified users, names and unknown entries. */
    public function test_identify_people_groups_results_by_status(): void
    {
        $user = User::factory()->create(['first_name' => 'Anna', 'last_name' => 'Müller']);

        $result = NameService::identifyPeople([
            'Anna Müller',
            'Petra Beispiel',
            'Küsterdienst',
        ]);

        /** @var User $identifiedUser */
        $identifiedUser = $result['identified_users'][0]['user'];
        $this->assertCount(1, $result['identified_users']);
        $this->assertSame($user->id, $identifiedUser->id);
        $this->assertCount(1, $result['identified_names']);
        $this->assertSame('Petra', $result['identified_names'][0]['first_name']);
        $this->assertCount(1, $result['unidentified']);
        $this->assertSame('Küsterdienst', $result['unidentified'][0]['input']);
    }

    /** A surname-only entry inherits the first name from a complete entry. */
    public function test_identify_people_uses_context_for_surname_only_entries(): void
    {
        $result = NameService::identifyPeople([
            'Wolfgang Amann',
            'Amann',
        ]);

        $this->assertCount(2, $result['identified_names']);
        $this->assertSame('Wolfgang', $result['identified_names'][1]['first_name']);
        $this->assertSame('Amann', $result['identified_names'][1]['last_name']);
    }

    /** An initial with a surname resolves against a matching complete entry. */
    public function test_identify_people_uses_context_for_initial_and_surname(): void
    {
        $result = NameService::identifyPeople([
            'Thomas Will',
            'T.Will',
        ]);

        $this->assertCount(2, $result['identified_names']);
        $this->assertSame('Thomas', $result['identified_names'][1]['first_name']);
        $this->assertSame('Will', $result['identified_names'][1]['last_name']);
    }

    /** A first-name-only entry inherits the surname from a complete entry. */
    public function test_identify_people_uses_context_for_first_name_only_entries(): void
    {
        $result = NameService::identifyPeople([
            'Sonja Plaumann',
            'Sonja',
        ]);

        $this->assertCount(2, $result['identified_names']);
        $this->assertSame('Sonja', $result['identified_names'][1]['first_name']);
        $this->assertSame('Plaumann', $result['identified_names'][1]['last_name']);
    }

    /** Scheduling comments are not treated as person names. */
    public function test_identify_people_rejects_comment_entries(): void
    {
        $result = NameService::identifyPeople([
            'Wolfgang Amann',
            'auf Familienzentrum gebucht, da das Opfer für Fam.zentrum abgekündigt',
        ]);

        $this->assertCount(1, $result['identified_names']);
        $this->assertCount(1, $result['unidentified']);
    }
}
