<?php

namespace Tests\Feature\Competition;

use App\Enums\DisciplineType;
use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Enums\UnitStatus;
use App\Models\AgeGroup;
use App\Models\Athlete;
use App\Models\Attempt;
use App\Models\Discipline;
use App\Models\Event;
use App\Models\Organisation;
use App\Models\ProgrammeItem;
use App\Models\StartPosition;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The field judge pad: the outbox sync, conflicts, corrections, the bar,
 * and handing a flight to the referee.
 */
class JudgePadTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    private User $judge;

    private Event $meet;

    private AgeGroup $girls;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->director = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::MeetDirector->value));
        $this->judge = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::FieldJudge->value));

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
     * A drawn flight of $count athletes for this discipline.
     */
    private function flight(string $code, DisciplineType $type, int $count = 3): Unit
    {
        $discipline = Discipline::factory()->create(['code' => $code, 'name' => $code, 'type' => $type, 'sort' => 1, 'wind_required' => in_array($code, ['LJ', 'TJ'], true)]);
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
            ->post(route('events.programme.heats', [$this->meet, $item]), ['mode' => 'flights', 'max_per_unit' => 12])
            ->assertSessionHasNoErrors();

        return Unit::query()->whereHas('round', fn ($q) => $q->where('programme_item_id', $item->id))->sole();
    }

    /**
     * @return list<int>
     */
    private function order(Unit $unit): array
    {
        return array_values($unit->startPositions()->orderBy('position')->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function sync(Unit $unit, array $items, ?User $as = null): array
    {
        $items = array_map(fn (array $item) => $item + ['uuid' => (string) Str::uuid(), 'unit' => $unit->id, 'type' => 'attempt'], $items);

        return $this->actingAs($as ?? $this->judge)
            ->postJson(route('results.sync'), ['client_id' => 'test-pad', 'items' => $items])
            ->assertOk()
            ->json('results');
    }

    public function test_judges_see_field_flights_and_the_pad(): void
    {
        $unit = $this->flight('LJ', DisciplineType::HorizontalJump);
        $this->flight('100M', DisciplineType::Track);

        $this->actingAs($this->judge)->get(route('judge.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('judge/Index')->has('units', 1)->where('units.0.kind', 'horizontal'));

        $this->actingAs($this->judge)->get(route('judge.pad', $unit))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('judge/Pad')
                ->has('snapshot.athletes', 3)
                ->where('snapshot.settings.rounds', 6)
                ->where('snapshot.settings.cut', 3));
    }

    public function test_the_pad_needs_the_field_judge_permission(): void
    {
        $unit = $this->flight('LJ', DisciplineType::HorizontalJump);
        $coach = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::TeamManager->value));

        $this->actingAs($coach)->get(route('judge.pad', $unit))->assertForbidden();
        $this->actingAs($coach)->postJson(route('results.sync'), ['items' => [['unit' => $unit->id]]])->assertForbidden();
    }

    public function test_track_units_are_not_judged_here(): void
    {
        $unit = $this->flight('100M', DisciplineType::Track);

        $this->actingAs($this->judge)->get(route('judge.pad', $unit))->assertNotFound();
        $this->assertSame('rejected', $this->sync($unit, [['athlete' => 1, 'round' => 1, 'result' => 'X']])[0]['status']);
    }

    public function test_attempts_are_recorded_once_and_start_the_flight(): void
    {
        $unit = $this->flight('LJ', DisciplineType::HorizontalJump);
        [$a] = $this->order($unit);
        $uuid = (string) Str::uuid();
        $item = ['uuid' => $uuid, 'athlete' => $a, 'round' => 1, 'result' => 'mark', 'mark' => '5.42'];

        $this->assertSame('ok', $this->sync($unit, [$item])[0]['status']);
        // The pad lost the answer and sent it again.
        $this->assertSame('duplicate', $this->sync($unit, [$item])[0]['status']);

        $attempt = Attempt::query()->sole();
        $this->assertSame(5420, $attempt->mark_numeric);
        $this->assertSame($this->judge->id, $attempt->entered_by);
        $this->assertSame('test-pad', $attempt->client_id);

        $unit->refresh();
        $this->assertSame(UnitStatus::InProgress, $unit->status);
        $this->assertSame(1, $unit->seq);
        $this->assertTrue($unit->round->programmeItem->hasStarted());
    }

    public function test_bad_input_is_refused_without_blocking_the_batch(): void
    {
        $unit = $this->flight('LJ', DisciplineType::HorizontalJump);
        [$a, $b] = $this->order($unit);

        $results = $this->sync($unit, [
            ['athlete' => $a, 'round' => 1, 'result' => 'mark', 'mark' => 'far'],
            ['athlete' => $a, 'round' => 7, 'result' => 'X'],
            ['athlete' => $a, 'round' => 1, 'result' => 'O'],
            ['athlete' => 999999, 'round' => 1, 'result' => 'X'],
            ['athlete' => $b, 'round' => 1, 'result' => 'mark', 'mark' => '5.10', 'wind' => 'gusty'],
            ['athlete' => $b, 'round' => 1, 'result' => 'mark', 'mark' => '5.10', 'wind' => '+1.4'],
        ]);

        $this->assertSame(['rejected', 'rejected', 'rejected', 'rejected', 'rejected', 'ok'], array_column($results, 'status'));
        $this->assertSame('1.4', (string) Attempt::query()->sole()->wind);
    }

    public function test_a_correction_must_name_the_attempt_it_replaces(): void
    {
        $unit = $this->flight('SP', DisciplineType::Throw);
        [$a] = $this->order($unit);
        $first = (string) Str::uuid();

        $this->sync($unit, [['uuid' => $first, 'athlete' => $a, 'round' => 1, 'result' => 'mark', 'mark' => '9.10']]);

        // A second pad that never saw it writes the same slot: conflict.
        $conflict = $this->sync($unit, [['athlete' => $a, 'round' => 1, 'result' => 'X']]);
        $this->assertSame('conflict', $conflict[0]['status']);
        $this->assertSame($first, $conflict[0]['current']['uuid']);

        // The proper correction supersedes it and keeps the history.
        $fixed = $this->sync($unit, [['athlete' => $a, 'round' => 1, 'result' => 'mark', 'mark' => '9.01', 'supersedes' => $first]]);
        $this->assertSame('ok', $fixed[0]['status']);
        $this->assertSame(2, $fixed[0]['current']['version']);
        $this->assertSame(2, Attempt::query()->count());
        $this->assertNotNull(Attempt::query()->where('uuid', $first)->value('superseded_at'));

        // Removing it, then writing the slot again.
        $void = $this->sync($unit, [['athlete' => $a, 'round' => 1, 'result' => 'void', 'supersedes' => $fixed[0]['uuid']]]);
        $this->assertSame('ok', $void[0]['status']);
        $this->assertSame('ok', $this->sync($unit, [['athlete' => $a, 'round' => 1, 'result' => 'X']])[0]['status']);
        $this->assertSame(['X'], $unit->currentAttempts()->pluck('result')->all());
    }

    public function test_the_snapshot_ranks_and_orders_the_flight(): void
    {
        $unit = $this->flight('LJ', DisciplineType::HorizontalJump);
        [$a, $b, $c] = $this->order($unit);

        $this->sync($unit, [
            ['athlete' => $a, 'round' => 1, 'result' => 'mark', 'mark' => '5.00'],
            ['athlete' => $b, 'round' => 1, 'result' => 'mark', 'mark' => '5.50'],
        ]);

        $this->actingAs($this->judge)->getJson(route('judge.snapshot', [$unit, 'seq' => 2]))
            ->assertExactJson(['changed' => false, 'seq' => 2]);

        $snapshot = $this->actingAs($this->judge)->getJson(route('judge.snapshot', $unit))->assertOk()->json('snapshot');
        $this->assertSame((string) $b, (string) $snapshot['standings']['ranking'][0]['key']);
        $this->assertSame(['key' => $c, 'round' => 1], $snapshot['standings']['order']['current']);
    }

    public function test_vertical_jumps_follow_the_bar(): void
    {
        $unit = $this->flight('HJ', DisciplineType::VerticalJump, 2);
        [$a, $b] = $this->order($unit);

        // No bar yet.
        $this->assertSame('rejected', $this->sync($unit, [['athlete' => $a, 'height' => 1200, 'attempt_no' => 1, 'result' => 'O']])[0]['status']);

        $heights = $this->sync($unit, [['type' => 'heights', 'heights' => [1250, 1200]]]);
        $this->assertSame('ok', $heights[0]['status']);
        $this->assertSame([1200, 1250], $unit->refresh()->settings['heights']);

        $results = $this->sync($unit, [
            ['athlete' => $a, 'height' => 1200, 'attempt_no' => 1, 'result' => 'X'],
            ['athlete' => $a, 'height' => 1200, 'attempt_no' => 3, 'result' => 'O'],
            ['athlete' => $a, 'height' => 1200, 'attempt_no' => 2, 'result' => 'O'],
            ['athlete' => $a, 'height' => 1200, 'attempt_no' => 3, 'result' => 'X'],
            ['athlete' => $b, 'height' => 1200, 'attempt_no' => 1, 'result' => '-'],
        ]);
        $this->assertSame(['ok', 'conflict', 'ok', 'rejected', 'ok'], array_column($results, 'status'));

        // Only the latest attempt at a height can be removed.
        $first = $results[0]['current']['uuid'];
        $this->assertSame('rejected', $this->sync($unit, [['athlete' => $a, 'height' => 1200, 'attempt_no' => 1, 'result' => 'void', 'supersedes' => $first]])[0]['status']);

        // A height with attempts cannot be taken away.
        $this->assertSame('rejected', $this->sync($unit, [['type' => 'heights', 'heights' => [1250]]])[0]['status']);

        $snapshot = $this->actingAs($this->judge)->getJson(route('judge.snapshot', $unit))->json('snapshot');
        $this->assertSame(1250, $snapshot['standings']['order']['height']);
        $this->assertSame(1200, $snapshot['standings']['ranking'][0]['best']);
    }

    public function test_finishing_locks_the_flight_until_a_referee_reopens_it(): void
    {
        $unit = $this->flight('LJ', DisciplineType::HorizontalJump);
        [$a] = $this->order($unit);
        $referee = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::FieldReferee->value));

        // Nothing to finish before the first attempt.
        $this->actingAs($this->judge)->post(route('judge.finish', $unit))->assertSessionHasErrors('status');

        $this->sync($unit, [['athlete' => $a, 'round' => 1, 'result' => 'X']]);
        $this->actingAs($this->judge)->post(route('judge.finish', $unit))->assertSessionHasNoErrors();
        $this->assertSame(UnitStatus::Provisional, $unit->refresh()->status);

        $this->assertSame('rejected', $this->sync($unit, [['athlete' => $a, 'round' => 2, 'result' => 'X']])[0]['status']);

        $this->actingAs($this->judge)->post(route('judge.reopen', $unit))->assertForbidden();
        $this->actingAs($referee)->post(route('judge.reopen', $unit))->assertSessionHasNoErrors();
        $this->assertSame(UnitStatus::InProgress, $unit->refresh()->status);
        $this->assertSame('ok', $this->sync($unit, [['athlete' => $a, 'round' => 2, 'result' => 'X']])[0]['status']);
    }

    public function test_field_rules_are_set_on_the_programme_item(): void
    {
        $unit = $this->flight('HJ', DisciplineType::VerticalJump, 2);
        $item = $unit->round->programmeItem;

        $this->actingAs($this->director)
            ->put(route('events.programme.field-rules', [$this->meet, $item]), ['start_height' => '1.35', 'increment' => 3, 'jump_off' => 1])
            ->assertSessionHasNoErrors();

        $this->assertSame(
            ['rounds' => 6, 'cut' => 3, 'finalists' => 8, 'start_height' => 1350, 'increment' => 30, 'jump_off' => true],
            $unit->round->refresh()->settings['field'],
        );

        $this->actingAs($this->director)
            ->put(route('events.programme.field-rules', [$this->meet, $item]), ['start_height' => 'high', 'increment' => 3])
            ->assertSessionHasErrors('start_height');
    }

    public function test_rounds_cannot_shrink_once_a_flight_has_started(): void
    {
        $unit = $this->flight('LJ', DisciplineType::HorizontalJump);
        $item = $unit->round->programmeItem;
        $route = route('events.programme.field-rules', [$this->meet, $item]);

        $this->actingAs($this->director)->put($route, ['rounds' => 4, 'cut' => 3, 'finalists' => 8])->assertSessionHasNoErrors();
        $this->sync($unit, [['athlete' => $this->order($unit)[0], 'round' => 1, 'result' => 'X']]);

        $this->actingAs($this->director)->put($route, ['rounds' => 3, 'cut' => 3, 'finalists' => 8])->assertSessionHasErrors('rounds');
        $this->actingAs($this->director)->put($route, ['rounds' => 6, 'cut' => 3, 'finalists' => 8])->assertSessionHasNoErrors();
        $this->assertSame(6, StartPosition::query()->first()?->unit->round->refresh()->settings['field']['rounds']);
    }
}
