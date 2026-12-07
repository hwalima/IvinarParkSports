<?php

namespace Tests\Feature\Live;

use App\Demo\DemoMeet;
use App\Enums\Role;
use App\Enums\UnitStatus;
use App\Models\Event;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\DisciplineSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\VenueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Week 6 tests run against the demo meet: a heat or flight at every stage.
 */
abstract class LiveTestCase extends TestCase
{
    use RefreshDatabase;

    protected Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, VenueSeeder::class, DisciplineSeeder::class]);
        $built = app(DemoMeet::class)->build('demo-pass-1234');
        $this->event = $built['event'];
    }

    protected function userWith(Role $role): User
    {
        return tap(User::factory()->create(), fn (User $user) => $user->assignRole($role->value));
    }

    protected function unit(string $gender, string $code): Unit
    {
        return Unit::query()
            ->whereHas('round.programmeItem', fn ($query) => $query->where('event_id', $this->event->id))
            ->whereHas('round.programmeItem.discipline', fn ($query) => $query->where('code', $code))
            ->whereHas('round.programmeItem.ageGroup', fn ($query) => $query->where('gender', $gender))
            ->sole();
    }

    protected function unitAt(UnitStatus $status): Unit
    {
        return Unit::query()->where('status', $status)->firstOrFail();
    }
}
