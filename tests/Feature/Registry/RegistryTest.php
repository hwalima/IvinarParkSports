<?php

namespace Tests\Feature\Registry;

use App\Enums\Role;
use App\Models\Athlete;
use App\Models\Organisation;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RegistryTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->director = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::MeetDirector->value));
    }

    public function test_officials_without_permission_are_kept_out(): void
    {
        $starter = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::Starter->value));

        $this->actingAs($starter)->get(route('registry.organisations.index'))->assertForbidden();
        $this->actingAs($starter)->get(route('registry.athletes.index'))->assertForbidden();
        $this->actingAs($starter)->get(route('registry.athletes.import'))->assertForbidden();
    }

    public function test_organisation_hierarchy_rules(): void
    {
        $this->actingAs($this->director)
            ->post(route('registry.organisations.store'), ['type' => 'province', 'name' => 'Matabeleland South'])
            ->assertSessionHasNoErrors();
        $province = Organisation::query()->where('name', 'Matabeleland South')->sole();

        // A province sits at the top: it cannot have a parent.
        $this->actingAs($this->director)
            ->post(route('registry.organisations.store'), ['type' => 'province', 'name' => 'Other', 'parent_id' => $province->id])
            ->assertSessionHasErrors('parent_id');

        // A school must belong to a district or cluster, not straight to a province.
        $this->actingAs($this->director)
            ->post(route('registry.organisations.store'), ['type' => 'school', 'name' => 'Filabusi High', 'parent_id' => $province->id])
            ->assertSessionHasErrors('parent_id');

        $this->actingAs($this->director)
            ->post(route('registry.organisations.store'), ['type' => 'district', 'name' => 'Insiza', 'parent_id' => $province->id])
            ->assertSessionHasNoErrors();
        $district = Organisation::query()->where('name', 'Insiza')->sole();

        Storage::fake('public');

        $this->actingAs($this->director)
            ->post(route('registry.organisations.store'), [
                'type' => 'school', 'name' => 'Filabusi High', 'code' => 'FHS', 'parent_id' => $district->id,
                'primary_colour' => '#0a0a0a', 'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
            ])
            ->assertSessionHasNoErrors();

        $school = Organisation::query()->where('code', 'FHS')->sole();
        $this->assertNotNull($school->logo_path);
        Storage::disk('public')->assertExists($school->logo_path);

        $this->actingAs($this->director)
            ->get(route('registry.organisations.index', ['type' => 'school']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('registry/Organisations')
                ->has('organisations.data', 1)
                ->where('organisations.data.0.parent_name', 'Insiza')
                ->where('counts.school', 1));
    }

    public function test_organisations_with_athletes_or_children_cannot_be_deleted(): void
    {
        $district = Organisation::factory()->district()->create();
        $school = Organisation::factory()->create(['parent_id' => $district->id]);
        Athlete::factory()->create(['organisation_id' => $school->id]);

        $this->actingAs($this->director)->delete(route('registry.organisations.destroy', $school))
            ->assertSessionHasErrors('organisation');
        $this->actingAs($this->director)->delete(route('registry.organisations.destroy', $district))
            ->assertSessionHasErrors('organisation');

        $empty = Organisation::factory()->create(['parent_id' => $district->id]);
        $this->actingAs($this->director)->delete(route('registry.organisations.destroy', $empty))
            ->assertSessionHasNoErrors();
        $this->assertSoftDeleted($empty);
    }

    public function test_athlete_crud_numbers_and_duplicates(): void
    {
        $school = Organisation::factory()->create();

        $data = [
            'first_name' => 'Tendai', 'last_name' => 'Moyo', 'gender' => 'female',
            'dob' => '2011-03-14', 'organisation_id' => $school->id, 'id_number' => '08-123456A08',
        ];

        $this->actingAs($this->director)->post(route('registry.athletes.store'), $data)->assertSessionHasNoErrors();

        $athlete = Athlete::query()->sole();
        $this->assertMatchesRegularExpression('/^A\d{5}$/', $athlete->athlete_number);
        $this->assertNotSame('08-123456A08', $athlete->getRawOriginal('id_number'), 'ID numbers are encrypted at rest.');
        $this->assertSame('08-123456A08', $athlete->id_number);

        // Same name, birthday and school (any letter case) is a duplicate.
        $this->actingAs($this->director)
            ->post(route('registry.athletes.store'), ['first_name' => 'TENDAI', 'last_name' => 'moyo'] + $data)
            ->assertSessionHasErrors('first_name');

        // Saving without an ID number keeps the stored one.
        $this->actingAs($this->director)
            ->put(route('registry.athletes.update', $athlete), ['first_name' => 'Tendai R.', 'id_number' => ''] + $data)
            ->assertSessionHasNoErrors();

        $athlete->refresh();
        $this->assertSame('Tendai R.', $athlete->first_name);
        $this->assertSame('08-123456A08', $athlete->id_number);

        $this->actingAs($this->director)
            ->get(route('registry.athletes.index', ['search' => 'Tendai']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('registry/athletes/Index')
                ->has('athletes.data', 1)
                ->where('athletes.data.0.has_id_number', true)
                ->missing('athletes.data.0.id_number'));

        $this->actingAs($this->director)->delete(route('registry.athletes.destroy', $athlete))->assertRedirect();
        $this->assertSoftDeleted($athlete);
    }

    public function test_excel_import_previews_then_commits_only_good_rows(): void
    {
        $school = Organisation::factory()->create(['code' => 'IPA', 'name' => 'Ivinar Park Academy']);
        Athlete::factory()->create([
            'first_name' => 'Sipho', 'last_name' => 'Ndlovu', 'gender' => 'male',
            'dob' => '2010-06-01', 'organisation_id' => $school->id,
        ]);

        $csv = implode("\n", [
            'First name,Surname,Gender,Date of birth,School',
            'Tendai,Moyo,F,14/03/2011,IPA',
            'Sipho,Ndlovu,M,2010-06-01,Ivinar Park Academy',
            'Nobody,Known,X,2011-01-01,IPA',
            'Rudo,Dube,Girl,2012-09-30,',
        ]);

        $file = UploadedFile::fake()->createWithContent('team.csv', $csv);

        $response = $this->actingAs($this->director)->post(route('registry.athletes.import.preview'), [
            'file' => $file,
            'default_school' => $school->id,
        ]);

        $response->assertSessionHasNoErrors();
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);
        $token = $query['token'];

        $this->actingAs($this->director)
            ->get(route('registry.athletes.import', ['token' => $token]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('registry/athletes/Import')
                ->where('preview.counts', ['ok' => 2, 'duplicate' => 1, 'error' => 1])
                ->where('preview.rows.0.dob', '2011-03-14'));

        $this->actingAs($this->director)
            ->post(route('registry.athletes.import.store'), ['token' => $token])
            ->assertRedirect(route('registry.athletes.index'));

        $this->assertSame(3, Athlete::query()->count());
        $this->assertTrue(Athlete::query()->where('first_name', 'Rudo')->where('organisation_id', $school->id)->exists());

        // The preview is single-use.
        $this->actingAs($this->director)
            ->post(route('registry.athletes.import.store'), ['token' => $token])
            ->assertRedirect(route('registry.athletes.import'));
        $this->assertSame(3, Athlete::query()->count());
    }

    public function test_import_rejects_a_sheet_without_the_needed_columns(): void
    {
        $file = UploadedFile::fake()->createWithContent('bad.csv', "Name,Colour\nTendai,Red");

        $this->actingAs($this->director)
            ->post(route('registry.athletes.import.preview'), ['file' => $file])
            ->assertSessionHasErrors('file');
    }

    public function test_template_downloads_as_xlsx(): void
    {
        $this->actingAs($this->director)
            ->get(route('registry.athletes.import.template'))
            ->assertOk()
            ->assertDownload();
    }
}
