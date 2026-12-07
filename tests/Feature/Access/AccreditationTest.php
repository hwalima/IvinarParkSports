<?php

namespace Tests\Feature\Access;

use App\Enums\AccreditationCategory;
use App\Enums\DisciplineType;
use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Models\AccessZone;
use App\Models\AgeGroup;
use App\Models\Athlete;
use App\Models\Credential;
use App\Models\Discipline;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Organisation;
use App\Models\ProgrammeItem;
use App\Models\User;
use App\Services\Access\CredentialSigner;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Accreditation (blueprint 06 §1–2): the zone matrix, issuing tags one by
 * one and in bulk, revoking and reissuing, and the print sheet.
 */
class AccreditationTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    private Event $meet;

    private Organisation $school;

    private ProgrammeItem $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->director = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::MeetDirector->value));

        $this->meet = Event::factory()->create([
            'status' => EventStatus::EntriesOpen,
            'starts_on' => '2027-02-12',
            'ends_on' => '2027-02-13',
        ]);
        /** @var AgeGroup $group */
        $group = $this->meet->ageGroups()->create([
            'code' => 'U17', 'gender' => 'female', 'dob_from' => '2010-01-01', 'dob_to' => '2012-12-31', 'sort' => 1,
        ]);
        $discipline = Discipline::factory()->create(['code' => '100', 'name' => '100 m', 'type' => DisciplineType::Track, 'sort' => 1, 'wind_required' => false]);
        $this->item = $this->meet->programmeItems()->create(['discipline_id' => $discipline->id, 'age_group_id' => $group->id]);
        $this->school = Organisation::factory()->create(['name' => 'Filabusi High']);
    }

    private function enter(?Organisation $school = null, EntryStatus $status = EntryStatus::Entered): Athlete
    {
        $school ??= $this->school;
        $athlete = Athlete::factory()->create(['organisation_id' => $school->id]);
        (new Entry)->forceFill([
            'programme_item_id' => $this->item->id,
            'athlete_id' => $athlete->id,
            'organisation_id' => $school->id,
            'status' => $status,
        ])->save();

        return $athlete;
    }

    private function url(string $suffix = ''): string
    {
        return "/events/{$this->meet->id}/accreditation".$suffix;
    }

    public function test_only_accreditation_managers_get_in(): void
    {
        $manager = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::TeamManager->value));
        $venue = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::VenueManager->value));

        $this->actingAs($manager)->get($this->url())->assertForbidden();
        $this->actingAs($manager)->post($this->url('/bulk'), ['kind' => 'athletes'])->assertForbidden();
        $this->actingAs($venue)->get($this->url())->assertOk();
    }

    public function test_index_creates_the_default_zone_matrix(): void
    {
        $this->enter();

        $this->actingAs($this->director)->get($this->url())
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('accreditation/Index')
                ->has('zones', 7)
                ->where('zones.0.name', 'Field of play')
                ->has('categories', 8)
                ->has('athletes', 1)
                ->where('signing.fallback', true));

        $this->assertSame(7, AccessZone::query()->where('event_id', $this->meet->id)->count());
    }

    public function test_bulk_issues_athletes_once_including_relay_runners(): void
    {
        $a = $this->enter();
        $this->enter(status: EntryStatus::Withdrawn);
        $runner = Athlete::factory()->create(['organisation_id' => $this->school->id]);
        (new Entry)->forceFill([
            'programme_item_id' => $this->item->id,
            'athlete_id' => null,
            'organisation_id' => $this->school->id,
            'team_name' => 'Filabusi A',
            'members' => [$a->id, $runner->id],
            'status' => EntryStatus::Entered,
        ])->save();

        $this->actingAs($this->director)->post($this->url('/bulk'), ['kind' => 'athletes'])->assertSessionHasNoErrors();
        $this->actingAs($this->director)->post($this->url('/bulk'), ['kind' => 'athletes'])->assertSessionHasNoErrors();

        $tags = Credential::query()->where('event_id', $this->meet->id)->get();
        $this->assertCount(2, $tags);
        $tag = $tags->firstWhere('holder_id', $a->id);
        $this->assertNotNull($tag);
        $this->assertSame(AccreditationCategory::Athlete, $tag->category);
        $this->assertSame('Filabusi High', $tag->organisation);
        $this->assertSame([1, 2, 6, 7], $tag->zones);
        $this->assertSame('2027-02-12', $tag->valid_from->format('Y-m-d'));
    }

    public function test_bulk_staff_maps_roles_to_categories(): void
    {
        $this->enter();
        $judge = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::FieldJudge->value));
        $both = tap(User::factory()->create(), fn (User $u) => $u->assignRole([Role::GateSteward->value, Role::TrackReferee->value]));
        $manager = tap(User::factory()->create(['organisation_id' => $this->school->id]), fn (User $u) => $u->assignRole(Role::TeamManager->value));
        $absent = tap(User::factory()->create(['organisation_id' => Organisation::factory()->create()->id]), fn (User $u) => $u->assignRole(Role::TeamManager->value));
        $nobody = User::factory()->create();

        $this->actingAs($this->director)->post($this->url('/bulk'), ['kind' => 'staff'])->assertSessionHasNoErrors();

        $by = Credential::query()->where('event_id', $this->meet->id)->get()->keyBy('holder_id');
        $this->assertSame(AccreditationCategory::TechnicalOfficial, $by[$judge->id]->category);
        $this->assertSame(AccreditationCategory::TechnicalOfficial, $by[$both->id]->category);
        $this->assertSame('Track Referee', $by[$both->id]->role_title);
        $this->assertSame(AccreditationCategory::TeamOfficial, $by[$manager->id]->category);
        $this->assertSame(AccreditationCategory::Staff, $by[$this->director->id]->category);
        $this->assertFalse($by->has($absent->id));
        $this->assertFalse($by->has($nobody->id));
    }

    public function test_issue_a_guest_and_one_live_tag_per_person(): void
    {
        $athlete = $this->enter();
        $outsider = Athlete::factory()->create();

        $base = ['name' => 'Press Photographer', 'organisation' => 'Chronicle', 'role_title' => 'Photographer', 'category' => 'media', 'zones' => [7, 4, 8], 'valid_from' => '2027-02-12', 'valid_to' => '2027-02-12'];
        $this->actingAs($this->director)->post($this->url(), $base + ['holder_type' => 'guest'])->assertSessionHasNoErrors();
        $guest = Credential::query()->where('name', 'Press Photographer')->sole();
        $this->assertSame([4, 7], $guest->zones);
        $this->assertNull($guest->holder_id);

        $athleteTag = ['holder_type' => 'athlete', 'holder_id' => $athlete->id, 'name' => 'A', 'category' => 'athlete', 'zones' => [1], 'valid_from' => '2027-02-12', 'valid_to' => '2027-02-13'];
        $this->actingAs($this->director)->post($this->url(), $athleteTag)->assertSessionHasNoErrors();
        $this->actingAs($this->director)->post($this->url(), $athleteTag)->assertSessionHasErrors('holder_id');
        $this->actingAs($this->director)->post($this->url(), ['holder_id' => $outsider->id] + $athleteTag)->assertSessionHasErrors('holder_id');
        $this->actingAs($this->director)->post($this->url(), ['valid_to' => '2027-02-01'] + $base + ['holder_type' => 'guest'])->assertSessionHasErrors('valid_to');
    }

    public function test_revoke_reissue_and_restore_rules(): void
    {
        $athlete = $this->enter();
        $this->actingAs($this->director)->post($this->url('/bulk'), ['kind' => 'athletes']);
        $first = Credential::query()->sole();

        $this->actingAs($this->director)->post($this->url("/{$first->id}/revoke"), ['reason' => 'Lost'])->assertSessionHasNoErrors();
        $first->refresh();
        $this->assertNotNull($first->revoked_at);
        $this->assertSame('Lost', $first->revoked_reason);
        $this->assertSame($this->director->id, $first->revoked_by);

        // Reissue, then the old tag cannot come back.
        $this->actingAs($this->director)->post($this->url('/bulk'), ['kind' => 'athletes']);
        $this->assertSame(2, Credential::query()->where('holder_id', $athlete->id)->count());
        $this->actingAs($this->director)->post($this->url("/{$first->id}/restore"))->assertSessionHasErrors('status');

        $second = Credential::query()->whereNull('revoked_at')->sole();
        $this->actingAs($this->director)->post($this->url("/{$second->id}/revoke"));
        $this->actingAs($this->director)->post($this->url("/{$first->id}/restore"))->assertSessionHasNoErrors();
        $this->assertNull($first->refresh()->revoked_at);
    }

    public function test_printed_tags_are_kept_and_unprinted_can_be_deleted(): void
    {
        $this->enter();
        $this->enter();
        $this->actingAs($this->director)->post($this->url('/bulk'), ['kind' => 'athletes']);
        [$a, $b] = Credential::query()->orderBy('id')->get()->all();

        $this->actingAs($this->director)->post($this->url('/printed'), ['ids' => [$a->id]])->assertSessionHasNoErrors();
        $this->actingAs($this->director)->post($this->url('/printed'), ['ids' => [$a->id]]);
        $this->assertSame(2, $a->refresh()->print_count);

        $this->actingAs($this->director)->delete($this->url("/{$a->id}"))->assertSessionHasErrors('status');
        $this->actingAs($this->director)->delete($this->url("/{$b->id}"))->assertSessionHasNoErrors();
        $this->assertSame(1, Credential::query()->count());
    }

    public function test_tags_of_another_event_are_out_of_reach(): void
    {
        $other = Event::factory()->create();
        $this->enter();
        $this->actingAs($this->director)->post($this->url('/bulk'), ['kind' => 'athletes']);
        $tag = Credential::query()->sole();

        $this->actingAs($this->director)->post("/events/{$other->id}/accreditation/{$tag->id}/revoke")->assertNotFound();
    }

    public function test_update_and_zone_matrix(): void
    {
        $this->enter();
        $this->actingAs($this->director)->post($this->url('/bulk'), ['kind' => 'athletes']);
        $tag = Credential::query()->sole();

        $this->actingAs($this->director)->put($this->url("/{$tag->id}"), [
            'name' => 'Rutendo Moyo', 'organisation' => 'Filabusi High', 'role_title' => 'Captain',
            'category' => 'athlete', 'zones' => [1, 2, 6, 7], 'valid_from' => '2027-02-12', 'valid_to' => '2027-02-13',
        ])->assertSessionHasNoErrors();
        $this->assertSame([1, 2, 6, 7], $tag->refresh()->zones);

        // Drop zone 6, rename zone 1, give media the field.
        $zones = AccessZone::query()->where('event_id', $this->meet->id)->where('number', '!=', 6)->orderBy('number')->get()
            ->map(fn (AccessZone $z) => [
                'number' => $z->number,
                'name' => $z->number === 1 ? 'Track and infield' : $z->name,
                'categories' => $z->number === 1 ? [...($z->categories ?? []), 'media'] : ($z->categories ?? []),
            ])->all();
        $this->actingAs($this->director)->put($this->url('/zones'), ['zones' => $zones])->assertSessionHasNoErrors();

        $this->assertSame([1, 2, 7], $tag->refresh()->zones);
        $this->assertSame(6, AccessZone::query()->where('event_id', $this->meet->id)->count());
        $this->assertSame('Track and infield', AccessZone::query()->where('event_id', $this->meet->id)->where('number', 1)->value('name'));

        $this->actingAs($this->director)->put($this->url('/zones'), ['zones' => [
            ['number' => 1, 'name' => 'A', 'categories' => []],
            ['number' => 1, 'name' => 'B', 'categories' => []],
        ]])->assertSessionHasErrors('zones.0.number');
    }

    public function test_print_sheet_carries_verifiable_codes(): void
    {
        $this->enter();
        $this->enter();
        $this->actingAs($this->director)->post($this->url('/bulk'), ['kind' => 'athletes']);
        [$a, $b] = Credential::query()->orderBy('id')->get()->all();
        $this->actingAs($this->director)->post($this->url('/printed'), ['ids' => [$a->id]]);

        // Default: live tags not printed yet.
        $this->actingAs($this->director)->get($this->url('/print'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('accreditation/Print')
                ->has('tags', 1)
                ->where('tags.0.id', $b->id));

        $response = $this->actingAs($this->director)->get($this->url('/print?ids='.$a->id.','.$b->id))->assertOk();
        $tags = $response->viewData('page')['props']['tags'];
        $this->assertCount(2, $tags);

        $printed = collect($tags)->firstWhere('id', $a->id);
        $payload = app(CredentialSigner::class)->verify($printed['code']);
        $this->assertNotNull($payload);
        $this->assertSame($a->uuid, $payload['c']);
        $this->assertSame($this->meet->id, $payload['e']);
    }
}
