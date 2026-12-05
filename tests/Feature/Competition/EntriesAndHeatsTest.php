<?php

namespace Tests\Feature\Competition;

use App\Enums\DisciplineType;
use App\Enums\EntryStatus;
use App\Enums\EventKind;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Models\AgeGroup;
use App\Models\Athlete;
use App\Models\Discipline;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Organisation;
use App\Models\ProgrammeItem;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EntriesAndHeatsTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    private Event $meet;

    private AgeGroup $girls;

    private Discipline $sprint;

    private Discipline $longJump;

    private Organisation $school;

    private Organisation $rival;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->director = $this->userWith(Role::MeetDirector);

        $this->meet = Event::factory()->create([
            'name' => 'District Meet',
            'status' => EventStatus::EntriesOpen,
            'starts_on' => '2027-03-13',
            'ends_on' => '2027-03-14',
        ]);
        $this->girls = $this->meet->ageGroups()->create([
            'code' => 'U17', 'gender' => 'female', 'dob_from' => '2010-01-01', 'dob_to' => '2012-12-31', 'sort' => 1,
        ]);
        $this->sprint = Discipline::factory()->create(['code' => '100M', 'name' => '100m', 'type' => DisciplineType::Track, 'sort' => 1]);
        $this->longJump = Discipline::factory()->create(['code' => 'LJ', 'name' => 'Long jump', 'type' => DisciplineType::HorizontalJump, 'sort' => 2]);

        $this->school = Organisation::factory()->create(['name' => 'Ivinar Park Academy', 'code' => 'IPA']);
        $this->rival = Organisation::factory()->create();
    }

    private function userWith(Role $role, array $attributes = []): User
    {
        return tap(User::factory()->create($attributes), fn (User $u) => $u->assignRole($role->value));
    }

    private function girl(?Organisation $school = null, array $attributes = []): Athlete
    {
        return Athlete::factory()->create($attributes + [
            'gender' => 'female',
            'dob' => '2011-05-05',
            'organisation_id' => ($school ?? $this->school)->id,
        ]);
    }

    private function programme(): void
    {
        $this->actingAs($this->director)
            ->post(route('events.programme.bulk', $this->meet), [
                'discipline_ids' => [$this->sprint->id, $this->longJump->id],
                'age_group_ids' => [$this->girls->id],
            ])
            ->assertSessionHasNoErrors();
    }

    private function item(Discipline $discipline): ProgrammeItem
    {
        return ProgrammeItem::query()->where('discipline_id', $discipline->id)->sole();
    }

    public function test_programme_is_built_in_bulk_without_duplicates(): void
    {
        $this->programme();
        $this->programme();

        $this->assertSame(2, $this->meet->programmeItems()->count());

        $this->actingAs($this->director)
            ->get(route('events.programme', $this->meet))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('events/Programme')->has('items', 2));
    }

    public function test_programme_only_exists_for_athletics(): void
    {
        $show = Event::factory()->kind(EventKind::TicketedShow)->create();

        $this->actingAs($this->director)->get(route('events.programme', $show))->assertNotFound();
        $this->actingAs($this->director)->get(route('events.entries', $show))->assertNotFound();
    }

    public function test_entry_rules_are_enforced(): void
    {
        $this->programme();
        $sprint = $this->item($this->sprint);
        $boy = Athlete::factory()->create(['gender' => 'male', 'dob' => '2011-05-05', 'organisation_id' => $this->school->id]);
        $tooOld = $this->girl(attributes: ['dob' => '2008-01-01']);
        [$a, $b, $c] = [$this->girl(), $this->girl(), $this->girl()];

        // Wrong gender and wrong age are refused.
        foreach ([$boy, $tooOld] as $athlete) {
            $this->actingAs($this->director)
                ->put(route('events.entries.sync', $this->meet), [
                    'athlete_id' => $athlete->id,
                    'items' => [['programme_item_id' => $sprint->id]],
                ])
                ->assertSessionHasErrors("items.{$sprint->id}");
        }

        // Two per school per item by default; the third is refused.
        foreach ([$a, $b] as $athlete) {
            $this->actingAs($this->director)
                ->put(route('events.entries.sync', $this->meet), [
                    'athlete_id' => $athlete->id,
                    'items' => [['programme_item_id' => $sprint->id, 'seed_mark' => '12.80']],
                ])
                ->assertSessionHasNoErrors();
        }

        $this->actingAs($this->director)
            ->put(route('events.entries.sync', $this->meet), [
                'athlete_id' => $c->id,
                'items' => [['programme_item_id' => $sprint->id]],
            ])
            ->assertSessionHasErrors("items.{$sprint->id}");

        $this->assertSame(12800, Entry::query()->where('athlete_id', $a->id)->value('seed_value'));

        // A bad seed mark is caught.
        $this->actingAs($this->director)
            ->put(route('events.entries.sync', $this->meet), [
                'athlete_id' => $a->id,
                'items' => [['programme_item_id' => $sprint->id, 'seed_mark' => 'quick']],
            ])
            ->assertSessionHasErrors("items.{$sprint->id}");

        // Raising the limit lets the third in.
        $this->actingAs($this->director)
            ->put(route('events.entry-rules.update', $this->meet), [
                'per_school_per_item' => 3, 'items_per_athlete' => 1, 'relay_reserves' => 2, 'bib_start' => 100,
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->director)
            ->put(route('events.entries.sync', $this->meet), [
                'athlete_id' => $c->id,
                'items' => [['programme_item_id' => $sprint->id]],
            ])
            ->assertSessionHasNoErrors();

        // …but one event per athlete now.
        $this->actingAs($this->director)
            ->put(route('events.entries.sync', $this->meet), [
                'athlete_id' => $c->id,
                'items' => [
                    ['programme_item_id' => $sprint->id],
                    ['programme_item_id' => $this->item($this->longJump)->id],
                ],
            ])
            ->assertSessionHasErrors('items');

        // Sending no items removes the athlete's entries.
        $this->actingAs($this->director)
            ->put(route('events.entries.sync', $this->meet), ['athlete_id' => $c->id])
            ->assertSessionHasNoErrors();
        $this->assertFalse(Entry::query()->where('athlete_id', $c->id)->exists());
    }

    public function test_team_manager_is_limited_to_their_school_and_the_deadline(): void
    {
        $this->programme();
        $sprint = $this->item($this->sprint);
        $mine = $this->girl();
        $theirs = $this->girl($this->rival);
        $manager = $this->userWith(Role::TeamManager, ['organisation_id' => $this->school->id]);

        $this->actingAs($manager)
            ->get(route('events.entries', ['event' => $this->meet, 'school' => $this->rival->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('events/Entries')
                ->where('canManageAll', false)
                ->where('filters.school', (string) $this->school->id)
                ->has('athletes', 1)
                ->where('athletes.0.id', $mine->id));

        $this->actingAs($manager)
            ->put(route('events.entries.sync', $this->meet), [
                'athlete_id' => $theirs->id,
                'items' => [['programme_item_id' => $sprint->id]],
            ])
            ->assertForbidden();

        $this->actingAs($manager)
            ->put(route('events.entries.sync', $this->meet), [
                'athlete_id' => $mine->id,
                'items' => [['programme_item_id' => $sprint->id]],
            ])
            ->assertSessionHasNoErrors();

        // Team Managers cannot touch the programme.
        $this->actingAs($manager)->get(route('events.programme', $this->meet))->assertForbidden();

        // After the deadline the manager is locked out…
        $this->meet->update(['entry_deadline' => now()->subHour()]);

        $this->actingAs($manager)
            ->put(route('events.entries.sync', $this->meet), ['athlete_id' => $mine->id])
            ->assertSessionHasErrors('entries');

        // …but the Technical Delegate can still make a late change.
        $delegate = $this->userWith(Role::TechnicalDelegate);
        $late = $this->girl();

        $this->actingAs($delegate)
            ->put(route('events.entries.sync', $this->meet), [
                'athlete_id' => $late->id,
                'items' => [['programme_item_id' => $sprint->id]],
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue(Entry::query()->where('athlete_id', $late->id)->value('is_late'));
    }

    public function test_team_manager_without_a_school_is_told_to_ask(): void
    {
        $manager = $this->userWith(Role::TeamManager);

        $this->actingAs($manager)->get(route('events.entries', $this->meet))->assertForbidden();
    }

    public function test_team_manager_accounts_need_a_school(): void
    {
        $admin = $this->userWith(Role::SuperAdmin);
        $payload = [
            'name' => 'Rudo Team', 'email' => 'rudo@example.test',
            'password' => 'a-Strong-pass-123!', 'password_confirmation' => 'a-Strong-pass-123!',
            'roles' => ['team-manager'], 'is_active' => true,
        ];

        $this->actingAs($admin)->post(route('admin.users.store'), $payload)->assertSessionHasErrors('organisation_id');

        $this->actingAs($admin)
            ->post(route('admin.users.store'), $payload + ['organisation_id' => $this->school->id])
            ->assertSessionHasNoErrors();

        $this->assertSame($this->school->id, User::query()->where('email', 'rudo@example.test')->value('organisation_id'));
    }

    public function test_heats_seed_into_lanes_and_start_lists_print(): void
    {
        $this->programme();
        $sprint = $this->item($this->sprint);
        $this->meet->update(['settings' => ['entries' => ['per_school_per_item' => 20]]]);

        foreach (range(1, 10) as $i) {
            $athlete = $this->girl();
            $this->actingAs($this->director)
                ->put(route('events.entries.sync', $this->meet), [
                    'athlete_id' => $athlete->id,
                    'items' => [['programme_item_id' => $sprint->id, 'seed_mark' => sprintf('12.%02d', $i)]],
                ])
                ->assertSessionHasNoErrors();
        }

        $this->actingAs($this->director)
            ->post(route('events.programme.heats', [$this->meet, $sprint]), ['mode' => 'lanes', 'lane_from' => 1, 'lane_to' => 8])
            ->assertSessionHasNoErrors();

        $round = $sprint->rounds()->with('units.startPositions')->sole();
        $this->assertCount(2, $round->units);
        $this->assertSame(10, $round->units->sum(fn ($unit) => $unit->startPositions->count()));

        // The two fastest are split between the heats and run in the middle lanes.
        $fastest = Entry::query()->orderBy('seed_value')->limit(2)->pluck('id');
        foreach ($round->units as $unit) {
            $top = $unit->startPositions->whereIn('entry_id', $fastest)->sole();
            $this->assertContains($top->lane, [3, 4, 5, 6]);
        }

        $this->actingAs($this->director)
            ->get(route('events.programme.start-list', [$this->meet, $sprint]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->director)
            ->get(route('events.start-lists', $this->meet))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($this->director)
            ->delete(route('events.programme.heats.clear', [$this->meet, $sprint]))
            ->assertSessionHasNoErrors();
        $this->assertSame(0, $sprint->rounds()->count());
    }

    public function test_bibs_are_given_out_once_and_print(): void
    {
        $this->programme();
        $sprint = $this->item($this->sprint);
        $this->meet->update(['settings' => ['entries' => ['bib_start' => 500]]]);
        [$a, $b] = [$this->girl(), $this->girl()];

        foreach ([$a, $b] as $athlete) {
            $this->actingAs($this->director)->put(route('events.entries.sync', $this->meet), [
                'athlete_id' => $athlete->id, 'items' => [['programme_item_id' => $sprint->id]],
            ]);
        }

        $this->actingAs($this->director)->post(route('events.bibs.store', $this->meet))->assertRedirect();
        $this->actingAs($this->director)->post(route('events.bibs.store', $this->meet))->assertRedirect();

        $bibs = $this->meet->eventAthletes()->orderBy('bib')->pluck('bib')->all();
        $this->assertSame([500, 501], $bibs);

        // A bib already in use is refused.
        $this->actingAs($this->director)
            ->put(route('events.bibs.update', $this->meet), ['athlete_id' => $a->id, 'bib' => $this->meet->eventAthletes()->where('athlete_id', $b->id)->value('bib')])
            ->assertSessionHasErrors('bib');

        $this->actingAs($this->director)
            ->get(route('events.bibs.print', $this->meet))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_entries_import_previews_then_commits_good_rows(): void
    {
        $this->programme();
        $tendai = $this->girl(attributes: ['first_name' => 'Tendai', 'last_name' => 'Moyo', 'dob' => '2011-03-14']);

        $csv = implode("\n", [
            'First name,Surname,Date of birth,School,Event,Seed mark',
            'Tendai,Moyo,14/03/2011,IPA,100m,12.90',
            'Tendai,Moyo,2011-03-14,IPA,LJ,4.80',
            'Nobody,Known,2011-01-01,IPA,100m,',
            'Tendai,Moyo,2011-03-14,IPA,Shot put,',
        ]);

        $response = $this->actingAs($this->director)->post(route('events.entries.import.preview', $this->meet), [
            'file' => UploadedFile::fake()->createWithContent('entries.csv', $csv),
        ]);

        $response->assertSessionHasNoErrors();
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);
        $token = $query['token'];

        $this->actingAs($this->director)
            ->get(route('events.entries.import', ['event' => $this->meet, 'token' => $token]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('events/EntryImport')
                ->where('preview.counts', ['ok' => 2, 'error' => 2]));

        $this->actingAs($this->director)
            ->post(route('events.entries.import.store', $this->meet), ['token' => $token])
            ->assertRedirect(route('events.entries', $this->meet));

        $this->assertSame(2, Entry::query()->where('athlete_id', $tendai->id)->where('status', EntryStatus::Entered)->count());
        $this->assertSame(4800, Entry::query()->where('programme_item_id', $this->item($this->longJump)->id)->value('seed_value'));

        $this->actingAs($this->director)
            ->get(route('events.entries.import.template', $this->meet))
            ->assertOk();
    }

    public function test_meets_hub_lists_athletics_meets_for_team_managers(): void
    {
        Event::factory()->kind(EventKind::VenueHire)->create();
        Event::factory()->create(['status' => EventStatus::Cancelled]);
        $manager = $this->userWith(Role::TeamManager, ['organisation_id' => $this->school->id]);

        $this->actingAs($manager)
            ->get(route('meets.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('events/Meets')
                ->has('meets', 1)
                ->where('meets.0.name', 'District Meet')
                ->where('scope', 'school')
                ->where('can.programme', false)
                ->where('can.entries', true));

        $this->actingAs($this->userWith(Role::GateSteward))->get(route('meets.index'))->assertForbidden();
    }
}
