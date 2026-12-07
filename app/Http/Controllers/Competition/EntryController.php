<?php

namespace App\Http\Controllers\Competition;

use App\Enums\EntryStatus;
use App\Enums\OrganisationType;
use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Organisation;
use App\Models\ProgrammeItem;
use App\Services\Entries\BibAllocator;
use App\Services\Entries\EntryRules;
use App\Support\Marks;
use App\Support\ProgrammePresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Entries (blueprint 05 §3). Team Managers see and change their own school;
 * the Meet Director and Technical Delegate see every school and can make
 * late changes after the deadline.
 */
class EntryController extends Controller
{
    public function __construct(private readonly EntryRules $rules) {}

    /**
     * School view: every eligible athlete of one school and what they are
     * entered in.
     */
    public function index(Request $request, Event $event, BibAllocator $bibs): Response
    {
        abort_unless($event->kind->isAthletics(), 404);

        $user = $request->user();
        $scope = $this->rules->schoolScope($user);
        $schoolId = $scope ?? ($request->integer('school') ?: null);
        $search = trim($request->string('search')->toString());

        $event->load('ageGroups');
        $items = $event->programmeItems()
            ->with('discipline', 'ageGroup', 'session', 'space', 'event')
            ->withCount(['entries' => fn ($query) => $query->where('status', EntryStatus::Entered)])
            ->get()
            ->sortBy(fn (ProgrammeItem $item) => sprintf('%05d|%05d|%s', $item->discipline->sort, $item->ageGroup->sort, $item->ageGroup->gender->value))
            ->values();

        $schoolEntries = $schoolId
            ? Entry::query()->whereIn('programme_item_id', $items->pluck('id'))->where('organisation_id', $schoolId)->get()
            : collect();

        $athletes = $schoolId ? $this->eligibleAthletes($event, $schoolId, $search) : collect();
        $bibNumbers = $bibs->bibs($event);

        $entriesByAthlete = $schoolEntries->whereNotNull('athlete_id')->groupBy('athlete_id');

        return Inertia::render('events/Entries', [
            'event' => ProgrammePresenter::event($event),
            'canManageAll' => $scope === null,
            'canManageBibs' => $user->can('entries.manage'),
            'schools' => $this->schoolOptions($scope),
            'filters' => ['school' => $schoolId ? (string) $schoolId : '', 'search' => $search],
            'items' => $items->map(fn (ProgrammeItem $item) => ProgrammePresenter::item($item) + [
                'school_count' => $schoolEntries->where('programme_item_id', $item->id)->where('status', EntryStatus::Entered)->count(),
            ]),
            'athletes' => $athletes->map(fn (Athlete $athlete) => [
                'id' => $athlete->id,
                'name' => $athlete->fullName(),
                'athlete_number' => $athlete->athlete_number,
                'gender' => $athlete->gender->value,
                'dob' => $athlete->dob->toDateString(),
                'age' => $athlete->ageAtEndOf($event->competitionYear()),
                'photo_url' => $athlete->photoUrl(),
                'bib' => $bibNumbers[$athlete->id] ?? null,
                'entries' => ($entriesByAthlete[$athlete->id] ?? collect())->map(fn (Entry $entry) => [
                    'id' => $entry->id,
                    'programme_item_id' => $entry->programme_item_id,
                    'seed_mark' => $entry->seed_mark,
                    'status' => $entry->status->value,
                    'is_late' => $entry->is_late,
                ])->values(),
            ])->values(),
            'relays' => $schoolEntries->whereNull('athlete_id')->map(fn (Entry $entry) => [
                'id' => $entry->id,
                'programme_item_id' => $entry->programme_item_id,
                'team_name' => $entry->team_name,
                'members' => array_map('intval', $entry->members ?? []),
                'seed_mark' => $entry->seed_mark,
                'status' => $entry->status->value,
                'is_late' => $entry->is_late,
            ])->values(),
            'summary' => [
                'entries' => Entry::query()->active()->whereIn('programme_item_id', $items->pluck('id'))->count(),
                'athletes' => $bibs->participantIds($event)->count(),
                'schools' => Entry::query()->active()->whereIn('programme_item_id', $items->pluck('id'))->distinct()->count('organisation_id'),
                'bibs' => count($bibNumbers),
            ],
        ]);
    }

    /**
     * Enter several athletes into one programme item (from the item page).
     * Athletes who break a rule are skipped and listed.
     */
    public function store(Request $request, Event $event): RedirectResponse
    {
        $data = $request->validate([
            'programme_item_id' => ['required', 'integer', Rule::exists('programme_items', 'id')->where('event_id', $event->id)],
            'athlete_ids' => ['required', 'array', 'min:1', 'max:100'],
            'athlete_ids.*' => ['integer', 'distinct', Rule::exists('athletes', 'id')->whereNull('deleted_at')],
        ]);

        $item = ProgrammeItem::query()->with('discipline', 'ageGroup', 'event')->findOrFail($request->integer('programme_item_id'));
        $added = 0;
        $skipped = [];

        foreach (Athlete::query()->with('school')->findMany($data['athlete_ids']) as $athlete) {
            $late = $this->rules->authorise($request->user(), $event, $athlete->organisation_id);

            if ($problem = $this->rules->problem($item, $athlete)) {
                $skipped[] = $problem;

                continue;
            }

            $item->entries()->create([
                'athlete_id' => $athlete->id,
                'organisation_id' => $athlete->organisation_id,
                'status' => EntryStatus::Entered,
                'is_late' => $late,
                'created_by' => $request->user()->id,
            ]);
            $added++;
        }

        if ($skipped !== []) {
            $this->toast(__('Entered :count. Skipped: :reasons', ['count' => $added, 'reasons' => implode(' ', $skipped)]), $added ? 'warning' : 'error');
        } else {
            $this->toast(trans_choice('{1} Entered 1 athlete.|[2,*] Entered :count athletes.', $added));
        }

        return back();
    }

    /**
     * Set exactly which items one athlete is entered in, with seed marks.
     * Items left out are removed (or withdrawn once heats are drawn).
     */
    public function sync(Request $request, Event $event): RedirectResponse
    {
        $data = $request->validate([
            'athlete_id' => ['required', 'integer', Rule::exists('athletes', 'id')->whereNull('deleted_at')],
            'items' => ['sometimes', 'array'],
            'items.*.programme_item_id' => ['required', 'integer', 'distinct', Rule::exists('programme_items', 'id')->where('event_id', $event->id)],
            'items.*.seed_mark' => ['nullable', 'string', 'max:16'],
        ]);

        $athlete = Athlete::query()->with('school')->findOrFail($request->integer('athlete_id'));
        $late = $this->rules->authorise($request->user(), $event, $athlete->organisation_id);

        $wanted = $request->collect('items')->keyBy(fn (array $row) => (int) $row['programme_item_id']);
        $items = ProgrammeItem::query()->with('discipline', 'ageGroup', 'event')->findMany($wanted->keys())->keyBy('id');
        $existing = Entry::query()->with('startPositions')
            ->where('athlete_id', $athlete->id)
            ->whereHas('programmeItem', fn ($query) => $query->where('event_id', $event->id))
            ->get()->keyBy('programme_item_id');

        $errors = [];
        $changes = [];
        $limit = $event->entryRules()['items_per_athlete'];

        if ($wanted->count() > $limit) {
            throw ValidationException::withMessages([
                'items' => __(':name can enter at most :limit events.', ['name' => $athlete->fullName(), 'limit' => $limit]),
            ]);
        }

        foreach ($wanted as $itemId => $row) {
            $item = $items[$itemId];
            $value = $this->seedValue($row['seed_mark'] ?? null, $item, "items.{$itemId}", $errors);
            $entry = $existing->get($itemId);

            if ($entry === null || $entry->status === EntryStatus::Withdrawn) {
                // The per-athlete limit was checked for the whole set above.
                $problem = $this->rules->problem($item, $athlete, $entry, checkAthleteLimit: false);

                if ($problem !== null) {
                    $errors["items.{$itemId}"] = $problem;

                    continue;
                }

                $changes[] = ['add', $item, $entry, $row['seed_mark'] ?? null, $value];
            } elseif ($entry->seed_mark !== ($row['seed_mark'] ?? null)) {
                $changes[] = ['mark', $item, $entry, $row['seed_mark'] ?? null, $value];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $removed = $existing->filter(fn (Entry $entry) => $entry->athlete_id && ! $wanted->has($entry->programme_item_id) && $entry->status === EntryStatus::Entered);

        DB::transaction(function () use ($changes, $removed, $athlete, $late, $request) {
            foreach ($changes as [$action, $item, $entry, $mark, $value]) {
                if ($action === 'add' && $entry === null) {
                    $item->entries()->create([
                        'athlete_id' => $athlete->id,
                        'organisation_id' => $athlete->organisation_id,
                        'seed_mark' => $mark,
                        'seed_value' => $value,
                        'status' => EntryStatus::Entered,
                        'is_late' => $late,
                        'created_by' => $request->user()->id,
                    ]);
                } else {
                    $entry->update(['seed_mark' => $mark, 'seed_value' => $value] + ($action === 'add' ? ['status' => EntryStatus::Entered, 'is_late' => $late] : []));
                }
            }

            foreach ($removed as $entry) {
                $this->removeOrWithdraw($entry);
            }
        });

        $this->toast(__('Entries for :name saved.', ['name' => $athlete->fullName()]));

        return back();
    }

    /**
     * A school relay team, with an optional squad.
     */
    public function relay(Request $request, Event $event, ?Entry $entry = null): RedirectResponse
    {
        $data = $request->validate([
            'programme_item_id' => ['required', 'integer', Rule::exists('programme_items', 'id')->where('event_id', $event->id)],
            'organisation_id' => ['required', 'integer', Rule::exists('organisations', 'id')->where('type', OrganisationType::School->value)],
            'team_name' => ['nullable', 'string', 'max:64'],
            'members' => ['nullable', 'array'],
            'members.*' => ['integer', 'distinct', Rule::exists('athletes', 'id')->whereNull('deleted_at')],
            'seed_mark' => ['nullable', 'string', 'max:16'],
        ]);

        $item = ProgrammeItem::query()->with('discipline', 'ageGroup', 'event')->findOrFail($request->integer('programme_item_id'));
        abort_unless($item->isRelay(), 422);

        $late = $this->rules->authorise($request->user(), $event, (int) $data['organisation_id']);
        $members = array_values(array_map('intval', $data['members'] ?? []));

        if ($problem = $this->rules->relayProblem($item, (int) $data['organisation_id'], $members, $entry)) {
            throw ValidationException::withMessages(['members' => $problem]);
        }

        $errors = [];
        $value = $this->seedValue($data['seed_mark'] ?? null, $item, 'seed_mark', $errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $school = Organisation::query()->findOrFail($request->integer('organisation_id'));
        $attributes = [
            'organisation_id' => $school->id,
            'team_name' => $data['team_name'] ?: ($school->short_name ?? $school->name),
            'members' => $members,
            'seed_mark' => $data['seed_mark'] ?? null,
            'seed_value' => $value,
        ];

        if ($entry) {
            $entry->update($attributes);
        } else {
            $item->entries()->create($attributes + ['status' => EntryStatus::Entered, 'is_late' => $late, 'created_by' => $request->user()->id]);
        }

        $this->toast($entry ? __('Relay team saved.') : __('Relay team entered.'));

        return back();
    }

    /**
     * Change a seed mark or the status of one entry (item page).
     */
    public function update(Request $request, Event $event, Entry $entry): RedirectResponse
    {
        if ($entry->athlete_id === null) {
            return $this->relay($request, $event, $entry);
        }

        $data = $request->validate([
            'seed_mark' => ['nullable', 'string', 'max:16'],
            'status' => ['required', Rule::enum(EntryStatus::class)],
        ]);

        $late = $this->rules->authorise($request->user(), $event, $entry->organisation_id);
        $item = $entry->programmeItem()->with('discipline', 'ageGroup', 'event')->firstOrFail();

        $errors = [];
        $value = $this->seedValue($data['seed_mark'] ?? null, $item, 'seed_mark', $errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if ($data['status'] === EntryStatus::Entered->value && $entry->status === EntryStatus::Withdrawn && $entry->athlete) {
            if ($problem = $this->rules->problem($item, $entry->athlete, $entry)) {
                throw ValidationException::withMessages(['status' => $problem]);
            }
        }

        $entry->update([
            'seed_mark' => $data['seed_mark'] ?? null,
            'seed_value' => $value,
            'status' => $data['status'],
            'is_late' => $entry->is_late || ($late && $entry->isDirty('status')),
        ]);

        $this->toast(__('Entry saved.'));

        return back();
    }

    public function destroy(Request $request, Event $event, Entry $entry): RedirectResponse
    {
        $this->rules->authorise($request->user(), $event, $entry->organisation_id);

        $withdrawn = $this->removeOrWithdraw($entry);

        $this->toast($withdrawn
            ? __(':name withdrawn. They keep their place in the start list as a non-starter.', ['name' => $entry->displayName()])
            : __(':name removed.', ['name' => $entry->displayName()]));

        return back();
    }

    /**
     * Once heats are drawn an entry is withdrawn, not deleted, so lanes do
     * not shift under officials' feet.
     */
    private function removeOrWithdraw(Entry $entry): bool
    {
        if ($entry->startPositions()->exists()) {
            $entry->update(['status' => EntryStatus::Withdrawn]);

            return true;
        }

        $entry->delete();

        return false;
    }

    /**
     * @param  array<string, string>  $errors
     */
    private function seedValue(?string $mark, ProgrammeItem $item, string $key, array &$errors): ?int
    {
        if (blank($mark)) {
            return null;
        }

        $unit = $item->discipline->type->unit();
        $value = Marks::parse($mark, $unit);

        if ($value === null) {
            $errors[$key] = $unit === 'time'
                ? self::message('Write times like 12.45 or 2:05.30.')
                : self::message('Write distances and heights in metres, like 5.42.');
        }

        return $value;
    }

    /**
     * Athletes of a school who fit at least one of the event's age groups.
     *
     * @return Collection<int, Athlete>
     */
    private function eligibleAthletes(Event $event, int $schoolId, string $search): Collection
    {
        $groups = $event->ageGroups;

        if ($groups->isEmpty()) {
            return collect();
        }

        return Athlete::query()
            ->where('organisation_id', $schoolId)
            ->where(function ($query) use ($groups) {
                foreach ($groups as $group) {
                    $query->orWhere(fn ($q) => $q->where('gender', $group->gender)
                        ->whereDate('dob', '>=', $group->dob_from)
                        ->whereDate('dob', '<=', $group->dob_to));
                }
            })
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
                ->where('first_name', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")
                ->orWhere('athlete_number', 'like', "%{$search}%")))
            ->orderBy('last_name')->orderBy('first_name')
            ->limit(400)
            ->get();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function schoolOptions(?int $scope): array
    {
        return array_values(Organisation::query()
            ->where('type', OrganisationType::School)
            ->when($scope, fn ($query) => $query->whereKey($scope))
            ->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->map(fn (Organisation $school) => ['value' => (string) $school->id, 'label' => $school->name.($school->code ? " ({$school->code})" : '')])
            ->all());
    }

    private static function message(string $key): string
    {
        return __($key);
    }
}
