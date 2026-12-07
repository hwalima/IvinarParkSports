<?php

namespace Tests\Feature\Competition;

use App\Enums\DisciplineType;
use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Enums\UnitStatus;
use App\Models\AgeGroup;
use App\Models\Athlete;
use App\Models\Discipline;
use App\Models\Event;
use App\Models\Organisation;
use App\Models\ProgrammeItem;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Track pads (blueprint 05 §7): the starter's START and recalls, the
 * timekeepers' watches and the hand-timing rule, the Chief Timekeeper's
 * desk, and the referee's sign-off through to publishing.
 */
class TrackPadTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    private User $starter;

    private User $timekeeper;

    private User $referee;

    private User $jury;

    private Event $meet;

    private AgeGroup $girls;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $make = fn (Role $role) => tap(User::factory()->create(), fn (User $u) => $u->assignRole($role->value));
        $this->director = $make(Role::MeetDirector);
        $this->starter = $make(Role::Starter);
        $this->timekeeper = $make(Role::Timekeeper);
        $this->referee = $make(Role::TrackReferee);
        $this->jury = $make(Role::JuryOfAppeal);

        $this->meet = Event::factory()->create([
            'status' => EventStatus::EntriesOpen,
            'starts_on' => now()->addDays(3)->toDateString(),
            'ends_on' => now()->addDays(3)->toDateString(),
        ]);
        $this->girls = $this->meet->ageGroups()->create([
            'code' => 'U17', 'gender' => 'female', 'dob_from' => '2010-01-01', 'dob_to' => '2012-12-31', 'sort' => 1,
        ]);
    }

    /**
     * One drawn heat of $count athletes in lanes.
     */
    private function heat(int $count = 3, string $code = '100M', bool $wind = true): Unit
    {
        $discipline = Discipline::factory()->create(['code' => $code, 'name' => $code, 'type' => DisciplineType::Track, 'sort' => 1, 'wind_required' => $wind]);
        $this->actingAs($this->director)
            ->post(route('events.programme.bulk', $this->meet), [
                'discipline_ids' => [$discipline->id],
                'age_group_ids' => [$this->girls->id],
            ])
            ->assertSessionHasNoErrors();
        $item = ProgrammeItem::query()->where('discipline_id', $discipline->id)->sole();

        $school = Organisation::factory()->create();
        for ($i = 0; $i < $count; $i++) {
            $athlete = Athlete::factory()->create(['gender' => 'female', 'dob' => '2011-05-05', 'organisation_id' => $school->id]);
            $item->entries()->create(['athlete_id' => $athlete->id, 'organisation_id' => $school->id, 'status' => EntryStatus::Entered]);
        }

        $this->actingAs($this->director)
            ->post(route('events.programme.heats', [$this->meet, $item]), ['mode' => 'lanes', 'lane_from' => 1, 'lane_to' => 8])
            ->assertSessionHasNoErrors();

        return Unit::query()->whereHas('round', fn ($q) => $q->where('programme_item_id', $item->id))->sole();
    }

    /**
     * Start position id => lane, by lane.
     *
     * @return array<int, int>
     */
    private function lanes(Unit $unit): array
    {
        return $unit->startPositions()->orderBy('lane')->pluck('lane', 'id')->map(fn ($lane) => (int) $lane)->all();
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function sync(Unit $unit, array $items, User $as): array
    {
        $items = array_map(fn (array $item) => $item + ['uuid' => (string) Str::uuid(), 'unit' => $unit->id], $items);

        return $this->actingAs($as)
            ->postJson(route('results.sync'), ['client_id' => 'test-pad', 'items' => $items])
            ->assertOk()
            ->json('results');
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Unit $unit): array
    {
        return $this->actingAs($this->timekeeper)
            ->getJson(route('track.snapshot', $unit))
            ->assertOk()
            ->json('snapshot');
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Unit $unit, int $athlete): array
    {
        return collect($this->snapshot($unit)['results'])->firstWhere('athlete', $athlete);
    }

    private function now(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    public function test_officials_see_heats_and_the_pads(): void
    {
        $unit = $this->heat();

        $this->actingAs($this->starter)->get(route('track.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('track/Index')
                ->has('units', 1)
                ->where('can.starter', true)
                ->where('can.desk', false));

        $this->actingAs($this->starter)->get(route('track.pad', [$unit, 'starter']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('track/Pad')
                ->where('role', 'starter')
                ->has('snapshot.athletes', 3)
                ->where('snapshot.settings.mode', 'lane')
                ->where('snapshot.settings.watches', 3)
                ->where('snapshot.settings.wind', true));

        $this->actingAs($this->starter)->get(route('track.pad', [$unit, 'desk']))->assertForbidden();
        $this->actingAs($this->timekeeper)->get(route('track.pad', [$unit, 'timekeeper']))->assertOk();
    }

    public function test_the_pads_need_a_track_role(): void
    {
        $unit = $this->heat();
        $coach = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::TeamManager->value));

        $this->actingAs($coach)->get(route('track.index'))->assertForbidden();
        $this->actingAs($coach)->get(route('track.pad', [$unit, 'starter']))->assertForbidden();
        $this->actingAs($coach)->postJson(route('results.sync'), ['items' => [['unit' => $unit->id]]])->assertForbidden();
        $this->actingAs($coach)->get(route('results.index'))->assertForbidden();
    }

    public function test_the_start_recall_and_a_second_start(): void
    {
        $unit = $this->heat();
        $at = $this->now();

        [$start] = $this->sync($unit, [['type' => 'start', 'at' => $at]], $this->starter);
        $this->assertSame('ok', $start['status']);
        $this->assertSame(UnitStatus::InProgress, $unit->fresh()->status);

        // A second START while the first stands is a conflict.
        [$again] = $this->sync($unit, [['type' => 'start', 'at' => $at + 500]], $this->starter);
        $this->assertSame('conflict', $again['status']);

        // Recall it; a second recall of the same start changes nothing.
        $recall = (string) Str::uuid();
        $this->sync($unit, [['uuid' => $recall, 'type' => 'recall', 'start' => $start['uuid']]], $this->starter);
        [$twice] = $this->sync($unit, [['type' => 'recall', 'start' => $start['uuid']]], $this->starter);
        $this->assertSame('duplicate', $twice['status']);

        [$restart] = $this->sync($unit, [['type' => 'start', 'at' => $at + 60_000]], $this->starter);
        $this->assertSame('ok', $restart['status']);

        $snapshot = $this->snapshot($unit);
        $this->assertSame($restart['uuid'], $snapshot['start']['uuid']);
        $this->assertSame(1, $snapshot['recalls']);

        // A start far from now means a broken clock on the phone.
        $other = $this->heat(2, '200M');
        [$wrong] = $this->sync($other, [['type' => 'start', 'at' => $at - 3 * 86_400_000]], $this->starter);
        $this->assertSame('rejected', $wrong['status']);
    }

    public function test_watches_give_the_official_time_by_the_hand_timing_rule(): void
    {
        $unit = $this->heat();
        [$first, $second] = array_keys($this->lanes($unit));
        $lane = $this->lanes($unit)[$first];
        $at = $this->now();

        $this->sync($unit, [['type' => 'start', 'at' => $at]], $this->starter);
        $answers = $this->sync($unit, [
            ['type' => 'stop', 'target' => 'lane', 'target_no' => $lane, 'watch_no' => 1, 'at' => $at + 12_310],
            ['type' => 'stop', 'target' => 'lane', 'target_no' => $lane, 'watch_no' => 2, 'at' => $at + 12_250],
            ['type' => 'stop', 'target' => 'lane', 'target_no' => $lane, 'watch_no' => 3, 'at' => $at + 12_420],
        ], $this->timekeeper);
        $this->assertSame(['ok', 'ok', 'ok'], array_column($answers, 'status'));

        // 12.4, 12.3 and 12.5 after reading up: the middle one counts.
        $row = $this->row($unit, $first);
        $this->assertSame(12_400, $row['time']);
        $this->assertSame('middle', $row['rule']);
        $this->assertSame(1, $row['place']);

        // Nobody timed the second athlete yet.
        $this->assertNull($this->row($unit, $second)['time']);
        $this->assertNull($this->row($unit, $second)['place']);
    }

    public function test_typed_times_clearing_and_conflicts(): void
    {
        $unit = $this->heat();
        $first = array_key_first($this->lanes($unit));
        $lane = $this->lanes($unit)[$first];
        $this->sync($unit, [['type' => 'start', 'at' => $this->now()]], $this->starter);

        [$typed] = $this->sync($unit, [['type' => 'stop', 'target' => 'lane', 'target_no' => $lane, 'watch_no' => 1, 'time' => '12.34']], $this->timekeeper);
        $this->assertSame('ok', $typed['status']);
        $this->assertSame(12_400, $this->row($unit, $first)['time']);
        $this->assertSame('single', $this->row($unit, $first)['rule']);

        // Another device changes the watch without naming the current time.
        [$clash] = $this->sync($unit, [['type' => 'stop', 'target' => 'lane', 'target_no' => $lane, 'watch_no' => 1, 'time' => '12.9']], $this->timekeeper);
        $this->assertSame('conflict', $clash['status']);

        [$cleared] = $this->sync($unit, [['type' => 'stop', 'target' => 'lane', 'target_no' => $lane, 'watch_no' => 1, 'void' => true, 'supersedes' => $typed['uuid']]], $this->timekeeper);
        $this->assertSame('ok', $cleared['status']);
        $this->assertNull($this->row($unit, $first)['time']);

        // Out of range or the wrong way of timing.
        $bad = $this->sync($unit, [
            ['type' => 'stop', 'target' => 'lane', 'target_no' => 9, 'watch_no' => 1, 'time' => '12.1'],
            ['type' => 'stop', 'target' => 'lane', 'target_no' => $lane, 'watch_no' => 4, 'time' => '12.1'],
            ['type' => 'stop', 'target' => 'place', 'target_no' => 1, 'watch_no' => 1, 'time' => '12.1'],
            ['type' => 'stop', 'target' => 'lane', 'target_no' => $lane, 'watch_no' => 2, 'time' => 'soon'],
        ], $this->timekeeper);
        $this->assertSame(['rejected', 'rejected', 'rejected', 'rejected'], array_column($bad, 'status'));
    }

    public function test_codes_cards_and_who_may_set_them(): void
    {
        $unit = $this->heat();
        [$a, $b, $c] = array_keys($this->lanes($unit));

        $answers = $this->sync($unit, [
            ['type' => 'athlete', 'athlete' => $a, 'status' => 'dns'],
            ['type' => 'athlete', 'athlete' => $b, 'status' => 'ok', 'warned' => true],
            ['type' => 'athlete', 'athlete' => $c, 'status' => 'dq', 'dq_rule' => 'TR16.8'],
        ], $this->starter);
        $this->assertSame(['ok', 'ok', 'ok'], array_column($answers, 'status'));

        $this->assertSame('dns', $this->row($unit, $a)['status']);
        $this->assertTrue($this->row($unit, $b)['warned']);
        $this->assertSame('TR16.8', $this->row($unit, $c)['dq_rule']);

        // The starter cannot time; the timekeeper cannot start.
        [$time] = $this->sync($unit, [['type' => 'athlete', 'athlete' => $b, 'status' => 'ok', 'time' => '12.1', 'supersedes' => $answers[1]['uuid']]], $this->starter);
        $this->assertSame('rejected', $time['status']);
        [$stop] = $this->sync($unit, [['type' => 'stop', 'target' => 'lane', 'target_no' => 1, 'watch_no' => 1, 'time' => '12.1']], $this->starter);
        $this->assertSame('rejected', $stop['status']);
        [$start] = $this->sync($unit, [['type' => 'start', 'at' => $this->now()]], $this->timekeeper);
        $this->assertSame('rejected', $start['status']);

        // The timekeeper may set a time by hand.
        [$manual] = $this->sync($unit, [['type' => 'athlete', 'athlete' => $b, 'status' => 'ok', 'warned' => true, 'time' => '12.13', 'supersedes' => $answers[1]['uuid']]], $this->timekeeper);
        $this->assertSame('ok', $manual['status']);
        // Read up to the tenth, like a watch.
        $this->assertSame(12_200, $this->row($unit, $b)['time']);
        $this->assertTrue($this->row($unit, $b)['manual']);
    }

    public function test_wind_and_the_finishing_order_split_equal_times(): void
    {
        $unit = $this->heat();
        $lanes = $this->lanes($unit);
        [$a, $b] = array_keys($lanes);
        $at = $this->now();
        $this->sync($unit, [['type' => 'start', 'at' => $at]], $this->starter);

        $this->sync($unit, [
            ['type' => 'stop', 'target' => 'lane', 'target_no' => $lanes[$a], 'watch_no' => 1, 'at' => $at + 12_310],
            ['type' => 'stop', 'target' => 'lane', 'target_no' => $lanes[$b], 'watch_no' => 1, 'at' => $at + 12_350],
            ['type' => 'wind', 'wind' => '+1.8'],
        ], $this->timekeeper);

        // Same time: the place is shared until the place judges decide.
        $this->assertSame(1, $this->row($unit, $a)['place']);
        $this->assertSame(1, $this->row($unit, $b)['place']);

        $this->sync($unit, [['type' => 'finish', 'order' => [$b, $a]]], $this->timekeeper);
        $this->assertSame(1, $this->row($unit, $b)['place']);
        $this->assertSame(2, $this->row($unit, $a)['place']);
        $this->assertSame('+1.8', $this->snapshot($unit)['wind']);

        [$bad] = $this->sync($unit, [['type' => 'wind', 'wind' => 'windy']], $this->timekeeper);
        $this->assertSame('rejected', $bad['status']);
    }

    public function test_distance_races_are_timed_by_finishing_place(): void
    {
        $unit = $this->heat(3, '1500M', false);
        $item = $unit->round->programmeItem;
        [$a, $b] = array_keys($this->lanes($unit));

        $this->actingAs($this->director)
            ->put(route('events.programme.track-rules', [$this->meet, $item]), ['mode' => 'place', 'watches' => 2])
            ->assertSessionHasNoErrors();

        $at = $this->now();
        $this->sync($unit, [['type' => 'start', 'at' => $at]], $this->starter);
        $this->sync($unit, [
            ['type' => 'stop', 'target' => 'place', 'target_no' => 1, 'watch_no' => 1, 'at' => $at + 290_010],
            ['type' => 'stop', 'target' => 'place', 'target_no' => 1, 'watch_no' => 2, 'at' => $at + 290_240],
            ['type' => 'stop', 'target' => 'place', 'target_no' => 2, 'watch_no' => 1, 'at' => $at + 295_000],
            ['type' => 'finish', 'order' => [$b, $a]],
        ], $this->timekeeper);

        // Two watches that differ: the slower one counts.
        $this->assertSame(290_300, $this->row($unit, $b)['time']);
        $this->assertSame('slower', $this->row($unit, $b)['rule']);
        $this->assertSame(295_000, $this->row($unit, $a)['time']);

        // Once a heat has started the rules are locked.
        $this->actingAs($this->director)
            ->put(route('events.programme.track-rules', [$this->meet, $item]), ['mode' => 'lane', 'watches' => 3])
            ->assertSessionHasErrors('watches');
    }

    public function test_from_the_timing_desk_to_published(): void
    {
        $unit = $this->heat();
        $first = array_key_first($this->lanes($unit));
        $this->sync($unit, [['type' => 'start', 'at' => $this->now()]], $this->starter);
        $this->sync($unit, [['type' => 'stop', 'target' => 'lane', 'target_no' => $this->lanes($unit)[$first], 'watch_no' => 1, 'time' => '12.3']], $this->timekeeper);

        // The Chief Timekeeper confirms: provisional, and the pads lock.
        $this->actingAs($this->timekeeper)->post(route('track.finish', $unit))->assertSessionHasNoErrors();
        $this->assertSame(UnitStatus::Provisional, $unit->fresh()->status);
        [$late] = $this->sync($unit, [['type' => 'stop', 'target' => 'lane', 'target_no' => $this->lanes($unit)[$first], 'watch_no' => 2, 'time' => '12.4']], $this->timekeeper);
        $this->assertSame('rejected', $late['status']);

        // Only a referee signs.
        $this->actingAs($this->timekeeper)->post(route('results.transition', $unit), ['action' => 'sign'])->assertForbidden();

        $this->actingAs($this->referee)->get(route('results.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('results/Index')
                ->has('units', 1)
                ->where('units.0.actions', ['reopen', 'sign']));

        $this->actingAs($this->referee)->post(route('results.transition', $unit), ['action' => 'sign'])->assertSessionHasNoErrors();
        $unit->refresh();
        $this->assertSame(UnitStatus::Official, $unit->status);
        $this->assertSame($this->referee->id, $unit->signed_by);
        $this->assertEqualsWithDelta(now()->addMinutes(30)->timestamp, $unit->protest_until->timestamp, 5);

        // Signing twice is a wrong state, not a second signature.
        $this->actingAs($this->referee)->post(route('results.transition', $unit), ['action' => 'sign'])->assertSessionHasErrors('status');

        // A protest needs a reason.
        $this->actingAs($this->referee)->post(route('results.transition', $unit), ['action' => 'protest'])->assertSessionHasErrors('note');
        $this->actingAs($this->referee)->post(route('results.transition', $unit), ['action' => 'protest', 'note' => 'Lane 4 says lane 5 stepped on the line'])->assertSessionHasNoErrors();
        $this->assertSame(UnitStatus::UnderProtest, $unit->fresh()->status);

        // The referee cannot decide it; the Jury of Appeal can.
        $this->actingAs($this->referee)->post(route('results.transition', $unit), ['action' => 'resolve', 'note' => 'Upheld'])->assertForbidden();
        $this->actingAs($this->jury)->post(route('results.transition', $unit), ['action' => 'resolve', 'note' => 'Rejected: no infringement on video'])->assertSessionHasNoErrors();
        $this->assertSame(UnitStatus::Final, $unit->fresh()->status);

        $this->actingAs($this->director)->post(route('results.transition', $unit), ['action' => 'publish'])->assertSessionHasNoErrors();
        $unit->refresh();
        $this->assertSame(UnitStatus::Published, $unit->status);
        $this->assertNotNull($unit->published_at);

        $this->actingAs($this->referee)->get(route('results.show', $unit))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('results/Show')
                ->where('unit.status', 'published')
                ->has('snapshot.results', 3)
                ->has('timeline', 5)
                ->where('timeline.2.note', 'Lane 4 says lane 5 stepped on the line'));
    }

    public function test_unsigning_reopening_and_the_window_closing_by_itself(): void
    {
        $unit = $this->heat();
        $this->sync($unit, [['type' => 'start', 'at' => $this->now()]], $this->starter);
        $this->actingAs($this->timekeeper)->post(route('track.finish', $unit))->assertSessionHasNoErrors();

        // The referee reopens with a reason, then the desk confirms again.
        $this->actingAs($this->referee)->post(route('track.reopen', $unit))->assertSessionHasNoErrors();
        $this->assertSame(UnitStatus::InProgress, $unit->fresh()->status);
        $this->actingAs($this->timekeeper)->post(route('track.finish', $unit))->assertSessionHasNoErrors();

        $this->actingAs($this->referee)->post(route('results.transition', $unit), ['action' => 'sign'])->assertSessionHasNoErrors();
        $this->actingAs($this->referee)->post(route('results.transition', $unit), ['action' => 'unsign'])->assertSessionHasNoErrors();
        $this->assertSame(UnitStatus::Provisional, $unit->fresh()->status);
        $this->actingAs($this->referee)->post(route('results.transition', $unit), ['action' => 'sign'])->assertSessionHasNoErrors();

        // Nothing happens before the window closes.
        $this->artisan('results:finalise')->assertSuccessful();
        $this->assertSame(UnitStatus::Official, $unit->fresh()->status);

        $this->travel(31)->minutes();
        $this->artisan('results:finalise')->assertSuccessful();
        $this->assertSame(UnitStatus::Final, $unit->fresh()->status);
    }

    public function test_the_clock_endpoint(): void
    {
        $before = $this->now();
        $now = $this->actingAs($this->timekeeper)->getJson(route('time'))
            ->assertOk()
            ->assertHeader('Cache-Control')
            ->json('now');

        $this->assertIsInt($now);
        $this->assertGreaterThanOrEqual($before, $now);
        $this->assertLessThan($before + 5_000, $now);

        auth()->logout();
        $this->getJson(route('time'))->assertUnauthorized();
    }
}
