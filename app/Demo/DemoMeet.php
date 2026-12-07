<?php

namespace App\Demo;

use App\Enums\EntryStatus;
use App\Enums\EventKind;
use App\Enums\EventStatus;
use App\Enums\Gender;
use App\Enums\MeetLevel;
use App\Enums\OrganisationType;
use App\Enums\Role;
use App\Models\AgeGroup;
use App\Models\Athlete;
use App\Models\Attempt;
use App\Models\Discipline;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Organisation;
use App\Models\Performance;
use App\Models\ProgrammeItem;
use App\Models\Space;
use App\Models\Unit;
use App\Models\User;
use App\Models\Venue;
use App\Results\FieldResults;
use App\Results\TrackResults;
use App\Results\UnitLifecycle;
use App\Services\Competition\HeatBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A ready-made showcase meet: one heat or flight left at every stage of the
 * results workflow, and one sign-in per official role, so each screen can
 * be tried without building a meet by hand first.
 *
 * Everything it makes is marked (events.settings.demo, school codes
 * DEMO-*, emails @demo.arena.test) so wipe() removes exactly that.
 */
final class DemoMeet
{
    public const EMAIL_DOMAIN = 'demo.arena.test';

    public const SCHOOL_PREFIX = 'DEMO-';

    public const NAME = 'DEMO · ARENA showcase meet';

    /**
     * Demo accounts: key => [name, role].
     */
    public const ACCOUNTS = [
        'director' => ['Demo Meet Director', Role::MeetDirector],
        'starter' => ['Demo Starter', Role::Starter],
        'timekeeper1' => ['Demo Timekeeper 1', Role::Timekeeper],
        'timekeeper2' => ['Demo Timekeeper 2', Role::Timekeeper],
        'timekeeper3' => ['Demo Timekeeper 3', Role::Timekeeper],
        'referee' => ['Demo Track Referee', Role::TrackReferee],
        'steward' => ['Demo Call Room Steward', Role::CallRoomSteward],
        'judge' => ['Demo Field Judge', Role::FieldJudge],
        'field-referee' => ['Demo Field Referee', Role::FieldReferee],
        'jury' => ['Demo Jury of Appeal', Role::JuryOfAppeal],
    ];

    private const SCHOOLS = [
        ['A', 'Demo Falcons High', '#1d4ed8'],
        ['B', 'Demo Eagles College', '#b91c1c'],
        ['C', 'Demo Lions Academy', '#a16207'],
        ['D', 'Demo Rhinos High', '#15803d'],
    ];

    private const GIRLS = ['Tariro', 'Rutendo', 'Nyasha', 'Chipo', 'Rumbidzai', 'Tendai', 'Ruvimbo', 'Vimbai', 'Kudzai', 'Nokuthula', 'Thandeka', 'Sibongile', 'Anesu', 'Faith', 'Natasha', 'Precious'];

    private const BOYS = ['Tinashe', 'Tafadzwa', 'Farai', 'Takudzwa', 'Simbarashe', 'Kudakwashe', 'Tapiwa', 'Blessing', 'Sipho', 'Bongani', 'Themba', 'Nkosana', 'Tatenda', 'Munashe', 'Ngoni', 'Ropafadzo'];

    private const SURNAMES = ['Moyo', 'Ncube', 'Sibanda', 'Dube', 'Ndlovu', 'Nyathi', 'Mpofu', 'Mutasa', 'Banda', 'Phiri', 'Gumbo', 'Zhou', 'Mhlanga', 'Khumalo', 'Tshuma', 'Chikwanha'];

    /** @var array<string, User> */
    private array $users = [];

    public function __construct(
        private readonly HeatBuilder $heats,
        private readonly TrackResults $track,
        private readonly FieldResults $field,
        private readonly UnitLifecycle $lifecycle,
    ) {}

    public static function exists(): bool
    {
        return self::events()->exists();
    }

    /**
     * Build the demo meet from scratch (an older one is removed first).
     *
     * @return array{event: Event, accounts: array<string, array{email: string, name: string, role: string}>, stages: list<array{item: string, stage: string, try: string}>}
     */
    public function build(string $password): array
    {
        $this->wipe();

        $venue = Venue::query()->orderBy('id')->first()
            ?? throw new RuntimeException('There is no venue yet. Run php artisan db:seed first.');

        return DB::transaction(function () use ($venue, $password) {
            $accounts = $this->accounts($password);
            $event = $this->event($venue);
            [$girls, $boys] = $this->ageGroups($event);
            [$girlAthletes, $boyAthletes] = $this->athletes();

            $stages = [];
            $at = now()->setTime(9, 0);
            $plan = [
                // discipline, age group, athletes, stage
                ['100m', $girls, $girlAthletes, 'ready'],
                ['100m', $boys, $boyAthletes, 'running'],
                ['200m', $girls, $girlAthletes, 'provisional'],
                ['200m', $boys, $boyAthletes, 'official'],
                ['400m', $girls, $girlAthletes, 'protest'],
                ['400m', $boys, $boyAthletes, 'final'],
                ['800m', $girls, $girlAthletes, 'published'],
                ['LJ', $girls, $girlAthletes, 'ready'],
                ['SP', $boys, $boyAthletes, 'running'],
                ['SP', $girls, $girlAthletes, 'provisional'],
            ];

            foreach ($plan as $i => [$code, $group, $athletes, $stage]) {
                $item = $this->item($event, $code, $group, $at->copy()->addMinutes(20 * $i));
                $this->enter($item, $athletes->slice(($i * 3) % 8, 8)->concat($athletes)->unique('id')->take(8));
                $unit = $this->draw($item);
                $stages[] = $this->advance($unit, $item, $stage);
            }

            return ['event' => $event, 'accounts' => $accounts, 'stages' => $stages];
        });
    }

    /**
     * Remove every demo meet, school, athlete and account. Returns what went.
     *
     * @return array{events: int, schools: int, athletes: int, users: int}
     */
    public function wipe(): array
    {
        return DB::transaction(function () {
            $events = self::events()->get();
            $schools = Organisation::withTrashed()->where('code', 'like', self::SCHOOL_PREFIX.'%')->get();
            $users = User::query()->where('email', 'like', '%@'.self::EMAIL_DOMAIN)->get();
            $athletes = Athlete::withTrashed()->whereIn('organisation_id', $schools->modelKeys())->get();

            $items = ProgrammeItem::query()->whereIn('event_id', $events->modelKeys())->get();
            $units = Unit::query()->whereHas('round', fn ($q) => $q->whereIn('programme_item_id', $items->modelKeys()))->pluck('id');
            $entries = Entry::query()->whereIn('programme_item_id', $items->modelKeys())->pluck('id');

            // The audit trail of the demo goes with it.
            DB::table('activity_log')
                ->where(function ($query) use ($events, $items, $units, $entries, $schools, $athletes, $users) {
                    $subjects = [
                        (new Event)->getMorphClass() => $events->modelKeys(),
                        (new ProgrammeItem)->getMorphClass() => $items->modelKeys(),
                        (new Unit)->getMorphClass() => $units->all(),
                        (new Entry)->getMorphClass() => $entries->all(),
                        (new Organisation)->getMorphClass() => $schools->modelKeys(),
                        (new Athlete)->getMorphClass() => $athletes->modelKeys(),
                    ];
                    foreach ($subjects as $type => $ids) {
                        $query->orWhere(fn ($q) => $q->where('subject_type', $type)->whereIn('subject_id', $ids));
                    }
                    $query->orWhere(fn ($q) => $q->where('causer_type', (new User)->getMorphClass())->whereIn('causer_id', $users->modelKeys()));
                })
                ->delete();

            $events->each(fn (Event $event) => $event->forceDelete());
            $athletes->each(fn (Athlete $athlete) => $athlete->forceDelete());
            $schools->each(fn (Organisation $school) => $school->forceDelete());
            $users->each(function (User $user) {
                $user->syncRoles([]);
                DB::table('sessions')->where('user_id', $user->id)->delete();
                $user->delete();
            });

            return [
                'events' => $events->count(),
                'schools' => $schools->count(),
                'athletes' => $athletes->count(),
                'users' => $users->count(),
            ];
        });
    }

    /**
     * @return Builder<Event>
     */
    private static function events(): Builder
    {
        return Event::withTrashed()->where('settings->demo', true);
    }

    /**
     * @return array<string, array{email: string, name: string, role: string}>
     */
    private function accounts(string $password): array
    {
        $out = [];

        foreach (self::ACCOUNTS as $key => [$name, $role]) {
            $user = new User(['name' => $name, 'email' => "{$key}@".self::EMAIL_DOMAIN, 'password' => $password]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->assignRole($role->value);

            $this->users[$key] = $user;
            $out[$key] = ['email' => $user->email, 'name' => $name, 'role' => $role->label()];
        }

        return $out;
    }

    private function event(Venue $venue): Event
    {
        return Event::query()->create([
            'venue_id' => $venue->id,
            'kind' => EventKind::AthleticsMeet,
            'name' => self::NAME,
            'organiser' => 'ARENA demo',
            'level' => MeetLevel::District,
            'status' => EventStatus::Live,
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->toDateString(),
            'notes' => 'Made by php artisan arena:demo for trying the app. Remove it with php artisan arena:demo --wipe.',
            'settings' => ['demo' => true, 'protest_minutes' => 30],
        ]);
    }

    /**
     * @return array{0: AgeGroup, 1: AgeGroup}
     */
    private function ageGroups(Event $event): array
    {
        $year = (int) now()->format('Y');
        $make = fn (string $gender, int $sort) => $event->ageGroups()->create([
            'code' => 'U17', 'gender' => $gender, 'sort' => $sort,
            'dob_from' => ($year - 16).'-01-01', 'dob_to' => ($year - 14).'-12-31',
        ]);

        return [$make('female', 1), $make('male', 2)];
    }

    /**
     * Sixteen girls and sixteen boys, four of each per school.
     *
     * @return array{0: Collection<int, Athlete>, 1: Collection<int, Athlete>}
     */
    private function athletes(): array
    {
        $year = (int) now()->format('Y') - 15;
        $girls = collect();
        $boys = collect();

        foreach (self::SCHOOLS as $s => [$letter, $name, $colour]) {
            $school = Organisation::query()->create([
                'type' => OrganisationType::School,
                'name' => $name,
                'code' => self::SCHOOL_PREFIX.$letter,
                'primary_colour' => $colour,
            ]);

            for ($n = 0; $n < 4; $n++) {
                $i = $s * 4 + $n;
                foreach ([[Gender::Female, self::GIRLS, $girls], [Gender::Male, self::BOYS, $boys]] as [$gender, $names, $list]) {
                    $list->push(Athlete::query()->create([
                        'first_name' => $names[$i],
                        'last_name' => self::SURNAMES[($i * 5 + ($gender === Gender::Male ? 3 : 0)) % 16],
                        'gender' => $gender,
                        'dob' => sprintf('%d-%02d-%02d', $year, ($i % 12) + 1, ($i % 27) + 1),
                        'organisation_id' => $school->id,
                    ]));
                }
            }
        }

        return [$girls, $boys];
    }

    private function item(Event $event, string $code, AgeGroup $group, \DateTimeInterface $at): ProgrammeItem
    {
        $discipline = Discipline::query()->where('code', $code)->first()
            ?? throw new RuntimeException("The {$code} discipline is missing. Run php artisan db:seed first.");

        $space = $discipline->space_type === null ? null : Space::query()
            ->where('venue_id', $event->venue_id)->where('type', $discipline->space_type->value)->where('is_active', true)
            ->orderBy('sort')->first();

        return $event->programmeItems()->create([
            'discipline_id' => $discipline->id,
            'age_group_id' => $group->id,
            'space_id' => $space?->id,
            'scheduled_at' => $at,
        ]);
    }

    /**
     * @param  Collection<int, Athlete>  $athletes
     */
    private function enter(ProgrammeItem $item, Collection $athletes): void
    {
        foreach ($athletes->values() as $athlete) {
            $item->entries()->create([
                'athlete_id' => $athlete->id,
                'organisation_id' => $athlete->organisation_id,
                'status' => EntryStatus::Entered,
                'created_by' => $this->users['director']->id,
            ]);
        }
    }

    private function draw(ProgrammeItem $item): Unit
    {
        $item->loadMissing('discipline');
        $field = $item->discipline->type->unit() !== 'time';

        if ($field) {
            $round = $this->heats->build($item, ['mode' => HeatBuilder::MODE_FLIGHTS, 'max_per_unit' => 12]);
            // Three rounds keep the demo short.
            $round->settings = ['field' => ['rounds' => 3, 'cut' => 3]] + (array) $round->settings;
            $round->save();
        } else {
            $round = $this->heats->build($item, ['mode' => HeatBuilder::MODE_LANES, 'lanes' => range(1, 8)]);
        }

        /** @var Unit */
        return $round->units()->sole();
    }

    /**
     * Take the heat or flight to the named stage, the way officials would.
     *
     * @return array{item: string, stage: string, try: string}
     */
    private function advance(Unit $unit, ProgrammeItem $item, string $stage): array
    {
        $item->loadMissing('discipline', 'ageGroup');
        $label = ($item->ageGroup->gender === Gender::Female ? 'Girls ' : 'Boys ').$item->ageGroup->code.' '.$item->discipline->name;
        $field = $item->discipline->type->unit() !== 'time';

        $field
            ? $this->fieldStage($unit, $stage)
            : $this->trackStage($unit, $stage);

        $unit->refresh();

        return [
            'item' => $label,
            'stage' => $unit->status->label(),
            'try' => match (true) {
                $stage === 'ready' && $field => 'Field judge pad: record attempts',
                $stage === 'ready' => 'Starter, then timekeepers: run the race',
                $stage === 'running' && $field => 'Field judge pad: finish the rounds',
                $stage === 'running' => 'Timekeepers stop the rest, desk confirms',
                $stage === 'provisional' => 'Results desk: referee signs',
                $stage === 'official' => 'Results desk: protest or close the window',
                $stage === 'protest' => 'Results desk: jury decides',
                $stage === 'final' => 'Results desk: director publishes',
                default => 'Done: see the published result',
            },
        ];
    }

    private function trackStage(Unit $unit, string $stage): void
    {
        if ($stage === 'ready') {
            return;
        }

        $code = $unit->round->programmeItem->discipline->code;
        [$base, $spread] = match ($code) {
            '100m' => [12_400, 1_300],
            '200m' => [25_600, 2_400],
            '400m' => [58_000, 5_000],
            default => [140_000, 12_000],
        };
        $lanes = $unit->startPositions()->orderBy('lane')->pluck('id', 'lane')->all();

        // The race started a little while ago (or just now, for the live one).
        $start = (int) floor(microtime(true) * 1000) - ($stage === 'running' ? 60_000 : 30 * 60_000);
        $this->track($unit, ['type' => 'start', 'at' => $start], 'starter');

        if ($stage === 'running') {
            // Lanes 1 to 5 are in; the timekeepers still owe lanes 6 to 8.
            foreach ($lanes as $lane => $id) {
                $watches = $lane <= 5 ? 3 : 0;
                $this->watches($unit, (int) $lane, $start, $base + (((int) $lane * 211) % $spread), $watches);
            }

            return;
        }

        foreach ($lanes as $lane => $id) {
            $lane = (int) $lane;
            if ($lane === 8) {
                $this->track($unit, ['type' => 'athlete', 'athlete' => $id, 'status' => Performance::DNS], 'referee');

                continue;
            }
            // Lane 2 has only two watches: the slower one counts.
            $this->watches($unit, $lane, $start, $base + (($lane * 211) % $spread), $lane === 2 ? 2 : 3);
        }

        if ($stage === 'protest') {
            $this->track($unit, ['type' => 'athlete', 'athlete' => $lanes[3], 'status' => Performance::DQ, 'dq_rule' => '17.3.1'], 'referee');
        }

        if ($unit->round->programmeItem->discipline->wind_required) {
            $this->track($unit, ['type' => 'wind', 'wind' => $stage === 'official' ? '+2.4' : '+1.1'], 'referee');
        }

        $this->finishAndSign($unit, $stage, 'referee');
    }

    /**
     * Up to three watches for one lane, a few hundredths apart. With only
     * two, they are far enough apart to disagree, so the slower one counts.
     */
    private function watches(Unit $unit, int $lane, int $start, int $time, int $count): void
    {
        $time -= $time % 100; // On a tenth, so the offsets decide the rounding.

        // Read up to tenths these give: all agree, two of three agree, all
        // three differ (the middle counts), or two that differ (the slower).
        $offsets = match (true) {
            $count === 2 => [50, 150],
            $lane === 7 => [20, 130, 250],
            $lane % 3 === 0 => [20, 40, 30],
            default => [20, 40, 130],
        };

        foreach ($offsets as $w => $offset) {
            if ($w >= $count) {
                break;
            }
            $this->track($unit, [
                'type' => 'stop', 'target' => 'lane', 'target_no' => $lane, 'watch_no' => $w + 1, 'at' => $start + $time + $offset,
            ], 'timekeeper'.($w + 1));
        }
    }

    private function fieldStage(Unit $unit, string $stage): void
    {
        if ($stage === 'ready') {
            return;
        }

        $order = $unit->startPositions()->orderBy('position')->pluck('id')->all();
        $rounds = $stage === 'running' ? 2 : 3;
        $base = $unit->round->programmeItem->ageGroup->gender === Gender::Female ? 920 : 1210;

        for ($round = 1; $round <= $rounds; $round++) {
            foreach ($order as $i => $id) {
                $item = ['type' => 'attempt', 'athlete' => $id, 'round' => $round];
                $item += ($i + $round) % 5 === 0
                    ? ['result' => Attempt::FOUL]
                    : ['result' => Attempt::MARK, 'mark' => number_format(($base + (($i * 37 + $round * 23) % 260)) / 100, 2, '.', '')];
                $this->send($this->field, $unit, $item, 'judge');
            }
        }

        if ($stage !== 'running') {
            $this->finishAndSign($unit, $stage, 'field-referee');
        }
    }

    private function finishAndSign(Unit $unit, string $stage, string $referee): void
    {
        $official = fn (string $key) => $this->users[$key];
        $this->lifecycle->apply($unit, 'finish', $official($referee), device: 'arena:demo');

        if ($stage === 'provisional') {
            return;
        }

        $this->lifecycle->apply($unit, 'sign', $official($referee), device: 'arena:demo');

        match ($stage) {
            'protest' => $this->lifecycle->apply($unit, 'protest', $official('jury'), 'Team manager for lane 3 says the runner did not step on the line.', 'arena:demo'),
            'final' => $this->lifecycle->apply($unit, 'finalise', $official($referee), device: 'arena:demo'),
            'published' => [
                $this->lifecycle->apply($unit, 'finalise', $official($referee), device: 'arena:demo'),
                $this->lifecycle->apply($unit, 'publish', $official('director'), device: 'arena:demo'),
            ],
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function track(Unit $unit, array $item, string $as): void
    {
        $this->send($this->track, $unit, $item, $as);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function send(TrackResults|FieldResults $results, Unit $unit, array $item, string $as): void
    {
        $answer = $results->apply($unit, $item + ['uuid' => (string) Str::uuid()], $this->users[$as], 'arena-demo');

        if ($answer['status'] !== 'ok') {
            throw new RuntimeException('The demo could not record '.($item['type'] ?? 'a change').': '.($answer['message'] ?? $answer['status']));
        }

        $unit->refresh();
    }
}
