<?php

namespace Tests\Feature\Competition;

use App\Enums\DisciplineType;
use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Enums\UnitStatus;
use App\Models\AgeGroup;
use App\Models\Athlete;
use App\Models\CallRoomCheck;
use App\Models\Discipline;
use App\Models\Event;
use App\Models\Organisation;
use App\Models\Performance;
use App\Models\ProgrammeItem;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The call room (blueprint 05 §9): open, check in, close (absent → DNS),
 * reopen for a latecomer.
 */
class CallRoomTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    private User $steward;

    private User $judge;

    private User $timekeeper;

    private Event $meet;

    private AgeGroup $girls;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $make = fn (Role $role) => tap(User::factory()->create(), fn (User $u) => $u->assignRole($role->value));
        $this->director = $make(Role::MeetDirector);
        $this->steward = $make(Role::CallRoomSteward);
        $this->judge = $make(Role::FieldJudge);
        $this->timekeeper = $make(Role::Timekeeper);

        $this->meet = Event::factory()->create([
            'status' => EventStatus::EntriesOpen,
            'starts_on' => now()->addDays(3)->toDateString(),
            'ends_on' => now()->addDays(3)->toDateString(),
        ]);
        $this->girls = $this->meet->ageGroups()->create([
            'code' => 'U17', 'gender' => 'female', 'dob_from' => '2010-01-01', 'dob_to' => '2012-12-31', 'sort' => 1,
        ]);
    }

    private function unit(DisciplineType $type, int $count = 3): Unit
    {
        $code = $type === DisciplineType::Track ? '100M' : 'LJ';
        $discipline = Discipline::factory()->create(['code' => $code, 'name' => $code, 'type' => $type, 'sort' => 1, 'wind_required' => false]);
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
            ->post(route('events.programme.heats', [$this->meet, $item]), $type === DisciplineType::Track
                ? ['mode' => 'lanes', 'lane_from' => 1, 'lane_to' => 8]
                : ['mode' => 'flights', 'max_per_unit' => 12])
            ->assertSessionHasNoErrors();

        return Unit::query()->whereHas('round', fn ($q) => $q->where('programme_item_id', $item->id))->sole();
    }

    /**
     * @return list<int>
     */
    private function positions(Unit $unit): array
    {
        return array_values($unit->startPositions()->orderBy('position')->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    private function checkIn(Unit $unit, int $position, bool $in = true, array $extra = []): TestResponse
    {
        return $this->actingAs($this->steward)->put(route('callroom.check', [$unit, $position]), ['checked_in' => $in] + $extra);
    }

    /**
     * @return array<int, string> start position => current performance status
     */
    private function statuses(Unit $unit): array
    {
        return $unit->performances()->whereNull('superseded_at')->pluck('status', 'start_position_id')->all();
    }

    public function test_the_steward_sees_the_list_and_the_unit(): void
    {
        $unit = $this->unit(DisciplineType::Track);

        $this->actingAs($this->steward)->get(route('callroom.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('callroom/Index')
                ->has('units', 1)
                ->where('units.0.athletes', 3)
                ->where('units.0.checked_in', 0)
                ->where('units.0.pending', true));

        $this->actingAs($this->steward)->get(route('callroom.show', $unit))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('callroom/Unit')
                ->where('snapshot.unit.track', true)
                ->has('snapshot.athletes', 3));
    }

    public function test_the_call_room_needs_its_permission(): void
    {
        $unit = $this->unit(DisciplineType::Track);
        [$a] = $this->positions($unit);

        foreach ([$this->judge, $this->timekeeper, $this->director] as $user) {
            $this->actingAs($user)->get(route('callroom.index'))->assertForbidden();
            $this->actingAs($user)->post(route('callroom.open', $unit))->assertForbidden();
            $this->actingAs($user)->put(route('callroom.check', [$unit, $a]), ['checked_in' => true])->assertForbidden();
        }
        $this->assertSame(UnitStatus::Scheduled, $unit->fresh()?->status);
    }

    public function test_check_in_needs_an_open_call_room(): void
    {
        $unit = $this->unit(DisciplineType::Track);
        [$a] = $this->positions($unit);

        $this->checkIn($unit, $a)->assertSessionHasErrors('status');
        $this->assertSame(0, CallRoomCheck::query()->count());
    }

    public function test_checking_in_is_idempotent_and_moves_seq_once(): void
    {
        $unit = $this->unit(DisciplineType::Track);
        [$a] = $this->positions($unit);

        $this->actingAs($this->steward)->post(route('callroom.open', $unit))->assertSessionHasNoErrors();
        $seq = $unit->fresh()?->seq;

        $this->checkIn($unit, $a)->assertSessionHasNoErrors();
        $this->checkIn($unit, $a)->assertSessionHasNoErrors();

        $check = CallRoomCheck::query()->sole();
        $this->assertSame($this->steward->id, $check->checked_by);
        $this->assertTrue($check->bib_ok);
        $this->assertSame($seq + 1, $unit->fresh()?->seq);

        // A bib problem and a note update the same check.
        $this->checkIn($unit, $a, true, ['bib_ok' => false, 'notes' => '  Spikes too long  '])->assertSessionHasNoErrors();
        $check->refresh();
        $this->assertFalse($check->bib_ok);
        $this->assertSame('Spikes too long', $check->notes);
        $this->assertSame($seq + 2, $unit->fresh()?->seq);

        // Undo, twice.
        $this->checkIn($unit, $a, false)->assertSessionHasNoErrors();
        $this->checkIn($unit, $a, false)->assertSessionHasNoErrors();
        $this->assertSame(0, CallRoomCheck::query()->count());
        $this->assertSame($seq + 3, $unit->fresh()?->seq);
    }

    public function test_an_athlete_from_another_unit_is_refused(): void
    {
        $unit = $this->unit(DisciplineType::Track);
        $other = $this->unit(DisciplineType::HorizontalJump);
        [$stranger] = $this->positions($other);

        $this->actingAs($this->steward)->post(route('callroom.open', $unit));
        $this->checkIn($unit, $stranger)->assertSessionHasErrors('athlete');
    }

    public function test_closing_marks_the_absent_dns_and_reopening_takes_it_back(): void
    {
        $unit = $this->unit(DisciplineType::Track, 4);
        [$a, $b, $c, $d] = $this->positions($unit);
        $unit->startPositions()->whereKey($d)->first()?->entry?->update(['status' => EntryStatus::Withdrawn]);

        $this->actingAs($this->steward)->post(route('callroom.open', $unit))->assertSessionHasNoErrors();
        $this->checkIn($unit, $a);
        $this->checkIn($unit, $b);

        $this->actingAs($this->steward)->post(route('callroom.close', $unit))->assertRedirect()->assertSessionHasNoErrors();
        $unit->refresh();
        $this->assertSame(UnitStatus::CallRoomClosed, $unit->status);
        // Only C: A and B are here, D withdrew.
        $this->assertSame([$c => Performance::DNS], $this->statuses($unit));
        $this->checkIn($unit, $c)->assertSessionHasErrors('status');

        // Closing twice is refused, not repeated.
        $this->actingAs($this->steward)->post(route('callroom.close', $unit))->assertSessionHasErrors('status');

        // C turns up late.
        $this->actingAs($this->steward)->post(route('callroom.reopen', $unit))->assertSessionHasNoErrors();
        $this->assertSame([$c => Performance::OK], $this->statuses($unit));
        $this->checkIn($unit, $c)->assertSessionHasNoErrors();
        $this->actingAs($this->steward)->post(route('callroom.close', $unit))->assertSessionHasNoErrors();
        $this->assertSame([$c => Performance::OK], $this->statuses($unit));

        // Append-only: the DNS version is kept, superseded.
        $versions = Performance::query()->where('start_position_id', $c)->orderBy('version')->get();
        $this->assertSame([Performance::DNS, Performance::OK], $versions->pluck('status')->all());
        $this->assertNotNull($versions[0]->superseded_at);
        $this->assertSame($versions[0]->id, $versions[1]->supersedes_id);

        $this->assertDatabaseHas('activity_log', ['subject_id' => $unit->id, 'event' => 'transition', 'description' => 'Call room closed']);
        $this->assertDatabaseHas('activity_log', ['subject_id' => $unit->id, 'event' => 'call-room', 'description' => 'Checked in']);
    }

    public function test_the_track_desk_sees_the_dns_and_start_still_runs_the_heat(): void
    {
        $unit = $this->unit(DisciplineType::Track);
        [$a, $b, $c] = $this->positions($unit);

        $this->actingAs($this->steward)->post(route('callroom.open', $unit));
        $this->checkIn($unit, $a);
        $this->checkIn($unit, $b);
        $this->actingAs($this->steward)->post(route('callroom.close', $unit));

        $rows = collect($this->actingAs($this->timekeeper)->getJson(route('track.snapshot', $unit))->assertOk()->json('snapshot.results'));
        $this->assertSame('dns', $rows->firstWhere('athlete', $c)['status']);
        $this->assertSame('ok', $rows->firstWhere('athlete', $a)['status']);
    }

    public function test_a_field_flight_skips_the_absent_but_ranks_them(): void
    {
        $unit = $this->unit(DisciplineType::HorizontalJump);
        [$a, $b, $c] = $this->positions($unit);

        $this->actingAs($this->steward)->post(route('callroom.open', $unit));
        $this->checkIn($unit, $b);
        $this->checkIn($unit, $c);
        $this->actingAs($this->steward)->post(route('callroom.close', $unit));

        $snapshot = $this->actingAs($this->judge)->getJson(route('judge.snapshot', $unit))->assertOk()->json('snapshot');
        $athletes = collect($snapshot['athletes'])->keyBy('id');
        $this->assertTrue($athletes[$a]['absent']);
        $this->assertFalse($athletes[$b]['absent']);
        // A is skipped: B jumps first.
        $this->assertSame(['key' => $b, 'round' => 1], $snapshot['standings']['order']['current']);
        $this->assertCount(3, $snapshot['standings']['ranking']);

        // The first attempt starts the flight.
        $this->actingAs($this->judge)->postJson(route('results.sync'), ['client_id' => 'test-pad', 'items' => [
            ['uuid' => (string) Str::uuid(), 'unit' => $unit->id, 'type' => 'attempt', 'athlete' => $b, 'round' => 1, 'result' => 'X'],
        ]])->assertOk();
        $this->assertSame(UnitStatus::InProgress, $unit->fresh()?->status);
    }
}
