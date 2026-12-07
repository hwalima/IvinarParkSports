<?php

namespace Tests\Feature\Officials;

use App\Enums\AssignmentRole;
use App\Enums\DisciplineType;
use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Models\AgeGroup;
use App\Models\Athlete;
use App\Models\Device;
use App\Models\Discipline;
use App\Models\Event;
use App\Models\EventAssignment;
use App\Models\Organisation;
use App\Models\ProgrammeItem;
use App\Models\StartSignal;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Devices and event assignments (blueprint 04 §2, 05 §11): pads register
 * as devices, a lost one is revoked, and one official writes per heat or
 * flight once the referee assigns one.
 */
class DevicesAndAssignmentsTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    private User $referee;

    private User $starter;

    private User $otherStarter;

    private User $timekeeper;

    private User $judge;

    private User $otherJudge;

    private User $steward;

    private Event $meet;

    private AgeGroup $girls;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $make = fn (Role $role) => tap(User::factory()->create(), fn (User $u) => $u->assignRole($role->value));
        $this->director = $make(Role::MeetDirector);
        $this->referee = $make(Role::TrackReferee);
        $this->starter = $make(Role::Starter);
        $this->otherStarter = $make(Role::Starter);
        $this->timekeeper = $make(Role::Timekeeper);
        $this->judge = $make(Role::FieldJudge);
        $this->otherJudge = $make(Role::FieldJudge);
        $this->steward = $make(Role::CallRoomSteward);

        $this->meet = Event::factory()->create([
            'status' => EventStatus::EntriesOpen,
            'starts_on' => now()->addDays(3)->toDateString(),
            'ends_on' => now()->addDays(3)->toDateString(),
        ]);
        $this->girls = $this->meet->ageGroups()->create([
            'code' => 'U17', 'gender' => 'female', 'dob_from' => '2010-01-01', 'dob_to' => '2012-12-31', 'sort' => 1,
        ]);
    }

    private function unit(DisciplineType $type, string $code): Unit
    {
        $discipline = Discipline::factory()->create(['code' => $code, 'name' => $code, 'type' => $type, 'sort' => 1, 'wind_required' => false]);
        $this->actingAs($this->director)
            ->post(route('events.programme.bulk', $this->meet), [
                'discipline_ids' => [$discipline->id],
                'age_group_ids' => [$this->girls->id],
            ])
            ->assertSessionHasNoErrors();
        $item = ProgrammeItem::query()->where('discipline_id', $discipline->id)->sole();

        $school = Organisation::factory()->create();
        for ($i = 0; $i < 3; $i++) {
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

    private function heat(): Unit
    {
        return $this->unit(DisciplineType::Track, '100M');
    }

    private function flight(): Unit
    {
        return $this->unit(DisciplineType::HorizontalJump, 'LJ');
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function send(Unit $unit, array $item, User $as, ?string $client = null): array
    {
        return $this->actingAs($as)
            ->postJson(route('results.sync'), [
                'client_id' => $client ?? 'test-pad',
                'items' => [$item + ['uuid' => (string) Str::uuid(), 'unit' => $unit->id]],
            ])
            ->assertOk()
            ->json('results.0');
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function assign(Unit $unit, AssignmentRole $role, User $user, array $values = [], string $scope = 'unit'): EventAssignment
    {
        return EventAssignment::query()->create($values + [
            'event_id' => $this->meet->id,
            'programme_item_id' => $scope === 'event' ? null : $unit->round->programme_item_id,
            'unit_id' => $scope === 'unit' ? $unit->id : null,
            'user_id' => $user->id,
            'role' => $role,
            'is_writer' => true,
            'assigned_by' => $this->director->id,
        ]);
    }

    private function register(User $as, string $uuid, string $type = 'starter'): Device
    {
        $this->actingAs($as)->postJson(route('devices.register'), ['uuid' => $uuid, 'type' => $type])->assertOk();
        // Tests share one session across users; real pads have their own.
        $this->flushSession();

        return Device::query()->where('uuid', $uuid)->sole();
    }

    private function now(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    // ---- Devices ---------------------------------------------------------

    public function test_a_pad_registers_its_device_and_its_writes_carry_it(): void
    {
        $unit = $this->heat();
        $uuid = (string) Str::uuid();
        $device = $this->register($this->starter, $uuid);

        $this->assertSame($this->starter->id, $device->user_id);
        $this->assertSame('starter', $device->type?->value);
        $this->assertNotNull($device->last_seen_at);

        // Registering again keeps the one row.
        $this->register($this->starter, $uuid);
        $this->assertSame(1, Device::query()->count());

        $answer = $this->send($unit, ['type' => 'start', 'at' => $this->now()], $this->starter, $uuid);
        $this->assertSame('ok', $answer['status']);
        $this->assertSame($device->id, StartSignal::query()->sole()->device_id);
    }

    public function test_a_revoked_device_is_signed_out_and_nothing_more_is_accepted(): void
    {
        $unit = $this->heat();
        $uuid = (string) Str::uuid();
        $device = $this->register($this->starter, $uuid);
        $token = $this->starter->fresh()->remember_token;

        $this->actingAs($this->director)
            ->post(route('devices.revoke', $device), ['reason' => 'Lost at the start line'])
            ->assertSessionHasNoErrors();

        $device->refresh();
        $this->assertTrue($device->isRevoked());
        $this->assertSame($this->director->id, $device->revoked_by);
        $this->assertNotSame($token, $this->starter->fresh()->remember_token);

        $response = $this->actingAs($this->starter)
            ->postJson(route('results.sync'), [
                'client_id' => $uuid,
                'items' => [['uuid' => (string) Str::uuid(), 'unit' => $unit->id, 'type' => 'start', 'at' => $this->now()]],
            ])
            ->assertOk()
            ->assertJsonPath('revoked', true);
        $this->assertSame('rejected', $response->json('results.0.status'));
        $this->assertSame(0, StartSignal::query()->count());
        $this->assertGuest();

        // Registering again from it is refused too.
        $this->actingAs($this->starter)->postJson(route('devices.register'), ['uuid' => $uuid])
            ->assertForbidden()
            ->assertJsonPath('revoked', true);
    }

    public function test_the_session_of_a_revoked_device_ends_on_its_next_page(): void
    {
        $device = $this->register($this->starter, (string) Str::uuid());
        $device->forceFill(['revoked_at' => now(), 'revoked_by' => $this->director->id])->save();

        $this->actingAs($this->starter)
            ->withSession([Device::SESSION => $device->id])
            ->get(route('track.index'))
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_devices_are_managed_by_the_meet_director(): void
    {
        $unit = $this->heat();
        $uuid = (string) Str::uuid();
        $used = $this->register($this->starter, $uuid);
        $this->send($unit, ['type' => 'start', 'at' => $this->now()], $this->starter, $uuid);
        $spare = $this->register($this->timekeeper, (string) Str::uuid(), 'timekeeper');

        $this->actingAs($this->starter)->get(route('devices.index'))->assertForbidden();
        $this->actingAs($this->starter)->post(route('devices.revoke', $used))->assertForbidden();

        $this->actingAs($this->director)->get(route('devices.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('officials/Devices')
                ->has('devices', 2)
                ->where('devices.0.results', fn ($n) => in_array($n, [0, 1], true)));

        $this->actingAs($this->director)->put(route('devices.update', $used), ['name' => 'Starter tablet'])->assertSessionHasNoErrors();
        $this->assertSame('Starter tablet', $used->fresh()->name);

        // A device that wrote results stays on record.
        $this->actingAs($this->director)->delete(route('devices.destroy', $used))->assertSessionHasErrors('status');
        $this->actingAs($this->director)->delete(route('devices.destroy', $spare))->assertSessionHasNoErrors();
        $this->assertModelMissing($spare);

        $this->actingAs($this->director)->post(route('devices.revoke', $used))->assertSessionHasNoErrors();
        $this->actingAs($this->director)->post(route('devices.restore', $used))->assertSessionHasNoErrors();
        $this->assertFalse($used->fresh()->isRevoked());
    }

    // ---- One writer per unit ---------------------------------------------

    public function test_with_no_assignment_any_official_with_the_role_writes(): void
    {
        $unit = $this->heat();

        $this->assertSame('ok', $this->send($unit, ['type' => 'start', 'at' => $this->now()], $this->otherStarter)['status']);
    }

    public function test_only_the_assigned_starter_writes_and_others_watch(): void
    {
        $unit = $this->heat();
        $this->assign($unit, AssignmentRole::Starter, $this->starter);

        $refused = $this->send($unit, ['type' => 'start', 'at' => $this->now()], $this->otherStarter);
        $this->assertSame('rejected', $refused['status']);
        $this->assertStringContainsString($this->starter->name, $refused['message']);

        $this->assertSame('ok', $this->send($unit, ['type' => 'start', 'at' => $this->now()], $this->starter)['status']);

        $this->actingAs($this->otherStarter)->get(route('track.pad', [$unit, 'starter']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('assignment.assigned', true)
                ->where('assignment.writer', false));
        $this->actingAs($this->starter)->get(route('track.pad', [$unit, 'starter']))
            ->assertInertia(fn (Assert $page) => $page->where('assignment.writer', true));
    }

    public function test_the_most_specific_assignment_wins(): void
    {
        $unit = $this->heat();
        $this->assign($unit, AssignmentRole::Starter, $this->starter, scope: 'event');
        $this->assign($unit, AssignmentRole::Starter, $this->otherStarter, scope: 'item');

        $this->assertSame('rejected', $this->send($unit, ['type' => 'start', 'at' => $this->now()], $this->starter)['status']);
        $this->assertSame('ok', $this->send($unit, ['type' => 'start', 'at' => $this->now()], $this->otherStarter)['status']);
    }

    public function test_a_watching_assignment_does_not_write(): void
    {
        $unit = $this->heat();
        $this->assign($unit, AssignmentRole::Starter, $this->starter, ['is_writer' => false]);
        $this->assign($unit, AssignmentRole::Starter, $this->otherStarter);

        $refused = $this->send($unit, ['type' => 'start', 'at' => $this->now()], $this->starter);
        $this->assertSame('rejected', $refused['status']);
        $this->assertStringContainsString('watching', $refused['message']);
    }

    public function test_a_timekeeper_writes_only_their_lane_and_watch(): void
    {
        $unit = $this->heat();
        $lane = (int) $unit->startPositions()->orderBy('lane')->value('lane');
        $this->send($unit, ['type' => 'start', 'at' => $this->now() - 12_000], $this->starter);
        $this->assign($unit, AssignmentRole::Timekeeper, $this->timekeeper, ['target_no' => $lane, 'watch_no' => 1]);

        $stop = fn (int $watch) => $this->send($unit, ['type' => 'stop', 'target' => 'lane', 'target_no' => $lane, 'watch_no' => $watch, 'at' => $this->now()], $this->timekeeper);

        $wrong = $stop(2);
        $this->assertSame('rejected', $wrong['status']);
        $this->assertStringContainsString("Lane {$lane} · watch 1", $wrong['message']);
        $this->assertSame('ok', $stop(1)['status']);
    }

    public function test_a_pinned_device_is_the_only_one_that_writes(): void
    {
        $unit = $this->heat();
        $pinned = (string) Str::uuid();
        $device = $this->register($this->starter, $pinned);
        $this->assign($unit, AssignmentRole::Starter, $this->starter, ['device_id' => $device->id]);

        $other = (string) Str::uuid();
        $this->register($this->starter, $other);
        $refused = $this->send($unit, ['type' => 'start', 'at' => $this->now()], $this->starter, $other);
        $this->assertSame('rejected', $refused['status']);
        $this->assertStringContainsString($device->name, $refused['message']);

        $this->assertSame('ok', $this->send($unit, ['type' => 'start', 'at' => $this->now()], $this->starter, $pinned)['status']);
    }

    public function test_a_change_already_stored_is_still_answered_as_a_duplicate(): void
    {
        $unit = $this->heat();
        $item = ['uuid' => (string) Str::uuid(), 'type' => 'start', 'at' => $this->now()];
        $this->assertSame('ok', $this->send($unit, $item, $this->starter)['status']);

        // The referee hands the heat to someone else; the pad re-sends.
        $this->assign($unit, AssignmentRole::Starter, $this->otherStarter);
        $this->assertSame('duplicate', $this->send($unit, $item, $this->starter)['status']);
    }

    public function test_a_field_flight_has_one_recorder(): void
    {
        $unit = $this->flight();
        $athlete = (int) $unit->startPositions()->orderBy('position')->value('id');
        $this->assign($unit, AssignmentRole::Recorder, $this->judge);

        $attempt = ['type' => 'attempt', 'athlete' => $athlete, 'round' => 1, 'result' => 'mark', 'mark' => '5.10'];
        $this->assertSame('rejected', $this->send($unit, $attempt, $this->otherJudge)['status']);
        $this->assertSame('ok', $this->send($unit, $attempt, $this->judge)['status']);

        $this->actingAs($this->otherJudge)->post(route('judge.finish', $unit))->assertSessionHasErrors('status');
        $this->actingAs($this->judge)->post(route('judge.finish', $unit))->assertSessionHasNoErrors();
    }

    public function test_the_call_room_follows_its_steward_assignment(): void
    {
        $unit = $this->heat();
        $other = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::CallRoomSteward->value));
        $this->assign($unit, AssignmentRole::CallRoomSteward, $this->steward);

        $this->actingAs($other)->post(route('callroom.open', $unit))->assertSessionHasErrors('status');
        $this->actingAs($other)->get(route('callroom.show', $unit))
            ->assertInertia(fn (Assert $page) => $page->where('assignment.writer', false));
        $this->actingAs($this->steward)->post(route('callroom.open', $unit))->assertSessionHasNoErrors();
    }

    // ---- Managing assignments --------------------------------------------

    public function test_the_referee_manages_assignments(): void
    {
        $unit = $this->heat();
        $itemId = $unit->round->programme_item_id;

        $this->actingAs($this->starter)->get(route('officials.index', $this->meet))->assertForbidden();
        $this->actingAs($this->referee)->get(route('officials.index', $this->meet))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('officials/Assignments')
                ->has('items', 1)
                ->has('roles', count(AssignmentRole::cases())));

        $this->actingAs($this->referee)->post(route('officials.store', $this->meet), [
            'role' => 'starter', 'user_id' => $this->starter->id, 'scope' => 'unit',
            'programme_item_id' => $itemId, 'unit_id' => $unit->id, 'is_writer' => 1,
        ])->assertSessionHasNoErrors();
        $assignment = EventAssignment::query()->sole();
        $this->assertSame($unit->id, $assignment->unit_id);

        // Hand over to another starter by editing it.
        $this->actingAs($this->referee)->put(route('officials.update', [$this->meet, $assignment]), [
            'role' => 'starter', 'user_id' => $this->otherStarter->id, 'scope' => 'unit',
            'programme_item_id' => $itemId, 'unit_id' => $unit->id, 'is_writer' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame($this->otherStarter->id, $assignment->fresh()->user_id);

        $this->actingAs($this->referee)->delete(route('officials.destroy', [$this->meet, $assignment]))->assertSessionHasNoErrors();
        $this->assertModelMissing($assignment);
    }

    public function test_assignments_are_checked(): void
    {
        $heat = $this->heat();
        $flight = $this->flight();
        $store = fn (array $data) => $this->actingAs($this->referee)->post(route('officials.store', $this->meet), $data + ['is_writer' => 1]);

        // The official must hold the role.
        $store(['role' => 'starter', 'user_id' => $this->judge->id, 'scope' => 'event'])->assertSessionHasErrors('user_id');
        // A recorder works on field events only.
        $store(['role' => 'recorder', 'user_id' => $this->judge->id, 'scope' => 'item', 'programme_item_id' => $heat->round->programme_item_id])->assertSessionHasErrors('role');
        // The heat must belong to the item.
        $store(['role' => 'starter', 'user_id' => $this->starter->id, 'scope' => 'unit', 'programme_item_id' => $heat->round->programme_item_id, 'unit_id' => $flight->id])->assertSessionHasErrors('unit_id');

        // One writer per watch.
        $lane = ['role' => 'timekeeper', 'scope' => 'unit', 'programme_item_id' => $heat->round->programme_item_id, 'unit_id' => $heat->id, 'target_no' => 3, 'watch_no' => 1];
        $store($lane + ['user_id' => $this->timekeeper->id])->assertSessionHasNoErrors();
        $store($lane + ['user_id' => $this->timekeeper->id])->assertSessionHasErrors('user_id');
        $second = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::Timekeeper->value));
        $store($lane + ['user_id' => $second->id])->assertSessionHasErrors('watch_no');
        $store(['watch_no' => 2] + $lane + ['user_id' => $second->id])->assertSessionHasNoErrors();

        // A revoked device cannot be pinned.
        $device = $this->register($this->starter, (string) Str::uuid());
        $device->forceFill(['revoked_at' => now()])->save();
        $store(['role' => 'starter', 'user_id' => $this->starter->id, 'scope' => 'event', 'device_id' => $device->id])->assertSessionHasErrors('device_id');
    }
}
