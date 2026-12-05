<?php

namespace Tests\Feature\Competition;

use App\Demo\DemoMeet;
use App\Enums\UnitStatus;
use App\Models\Athlete;
use App\Models\Event;
use App\Models\HandTime;
use App\Models\Organisation;
use App\Models\Unit;
use App\Models\User;
use App\Results\TrackResults;
use Database\Seeders\DisciplineSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\VenueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * php artisan arena:demo: a showcase meet with a unit at every stage.
 */
class DemoMeetTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'demo-pass-1234';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seed([RolesAndPermissionsSeeder::class, VenueSeeder::class, DisciplineSeeder::class]);
    }

    /**
     * @return array<string, UnitStatus>
     */
    private function stages(): array
    {
        return Unit::query()
            ->with('round.programmeItem.discipline', 'round.programmeItem.ageGroup')
            ->get()
            ->mapWithKeys(fn (Unit $unit) => [
                $unit->round->programmeItem->ageGroup->gender->value.' '.$unit->round->programmeItem->discipline->code => $unit->status,
            ])
            ->all();
    }

    public function test_it_builds_a_unit_at_every_stage(): void
    {
        $this->artisan('arena:demo', ['--password' => self::PASSWORD])->assertSuccessful();

        $this->assertSame([
            'female 100m' => UnitStatus::Scheduled,
            'male 100m' => UnitStatus::InProgress,
            'female 200m' => UnitStatus::Provisional,
            'male 200m' => UnitStatus::Official,
            'female 400m' => UnitStatus::UnderProtest,
            'male 400m' => UnitStatus::Final,
            'female 800m' => UnitStatus::Published,
            'female LJ' => UnitStatus::Scheduled,
            'male SP' => UnitStatus::InProgress,
            'female SP' => UnitStatus::Provisional,
        ], $this->stages());

        $official = Unit::query()->where('status', UnitStatus::Official)->sole();
        $this->assertTrue($official->protest_until->isFuture());
        $this->assertSame(8, $official->startPositions()->count());
        $this->assertGreaterThan(0, HandTime::query()->where('unit_id', $official->id)->count());

        // Every case of the hand-timing rule is there to show.
        $rules = collect(app(TrackResults::class)->snapshot($official)['results'])->pluck('rule')->filter()->unique()->sort()->values()->all();
        $this->assertSame(['agree', 'majority', 'middle', 'none', 'slower'], $rules);

        $this->assertSame(count(DemoMeet::ACCOUNTS), User::query()->where('email', 'like', '%@'.DemoMeet::EMAIL_DOMAIN)->count());
        Storage::disk('local')->assertExists('demo-accounts.txt');
    }

    public function test_demo_accounts_can_sign_in_and_reach_their_screens(): void
    {
        $this->artisan('arena:demo', ['--password' => self::PASSWORD])->assertSuccessful();
        $ready = Unit::query()->where('status', UnitStatus::Scheduled)
            ->whereHas('round.programmeItem.discipline', fn ($q) => $q->where('code', '100m'))->sole();

        $this->post(route('login.store'), ['email' => 'starter@'.DemoMeet::EMAIL_DOMAIN, 'password' => self::PASSWORD]);
        $this->assertAuthenticated();
        $this->get(route('track.pad', [$ready, 'starter']))->assertOk();

        $referee = User::query()->where('email', 'referee@'.DemoMeet::EMAIL_DOMAIN)->sole();
        $this->actingAs($referee)->get(route('results.index'))->assertOk();
    }

    public function test_running_it_again_resets_the_demo(): void
    {
        $this->artisan('arena:demo', ['--password' => self::PASSWORD])->assertSuccessful();
        $this->artisan('arena:demo', ['--password' => self::PASSWORD])->assertSuccessful();

        $this->assertSame(1, Event::query()->where('settings->demo', true)->count());
        $this->assertSame(10, Unit::query()->count());
    }

    public function test_wipe_removes_only_the_demo(): void
    {
        $mine = Event::factory()->create();
        $school = Organisation::factory()->create();
        $athlete = Athlete::factory()->create(['organisation_id' => $school->id]);
        $admin = User::factory()->create();

        $this->artisan('arena:demo', ['--password' => self::PASSWORD])->assertSuccessful();
        $this->artisan('arena:demo', ['--wipe' => true])->assertSuccessful();

        $this->assertSame(0, Event::withTrashed()->where('settings->demo', true)->count());
        $this->assertSame(0, Unit::query()->count());
        $this->assertSame(0, Organisation::withTrashed()->where('code', 'like', DemoMeet::SCHOOL_PREFIX.'%')->count());
        $this->assertSame(0, User::query()->where('email', 'like', '%@'.DemoMeet::EMAIL_DOMAIN)->count());
        $this->assertSame(0, DB::table('activity_log')->where('log_name', 'results')->count());
        Storage::disk('local')->assertMissing('demo-accounts.txt');

        $this->assertModelExists($mine);
        $this->assertModelExists($school);
        $this->assertModelExists($athlete);
        $this->assertModelExists($admin);
    }

    public function test_it_refuses_production_without_force(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->artisan('arena:demo')->assertFailed();
        $this->assertFalse(DemoMeet::exists());
    }
}
