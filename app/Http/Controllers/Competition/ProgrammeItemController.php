<?php

namespace App\Http\Controllers\Competition;

use App\Enums\EntryStatus;
use App\Enums\OrganisationType;
use App\Events\UnitUpdated;
use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Organisation;
use App\Models\ProgrammeItem;
use App\Models\Round;
use App\Models\StartPosition;
use App\Models\Unit;
use App\Results\FieldSettings;
use App\Results\TrackSettings;
use App\Services\Competition\HeatBuilder;
use App\Services\Entries\BibAllocator;
use App\Support\Marks;
use App\Support\ProgrammePresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One programme item: its entries and its heats or flights (blueprint 05 §4).
 */
class ProgrammeItemController extends Controller
{
    public function show(Request $request, Event $event, ProgrammeItem $programmeItem, BibAllocator $bibs): Response
    {
        $item = $programmeItem->load('discipline', 'ageGroup', 'session', 'space', 'event.venue');
        $item->loadCount(['entries' => fn ($query) => $query->where('status', EntryStatus::Entered)]);
        $bibNumbers = $bibs->bibs($event);

        $entries = $item->entries()->with('athlete', 'school')->get();
        $memberNames = Athlete::query()->whereKey($entries->pluck('members')->flatten()->filter()->all())
            ->get()->mapWithKeys(fn (Athlete $athlete) => [$athlete->id => $athlete->fullName()]);

        $round = $item->rounds()->with('units.startPositions')->first();
        $placement = [];
        foreach ($round->units ?? [] as $unit) {
            foreach ($unit->startPositions as $position) {
                $placement[$position->entry_id] = ['unit' => $unit->number, 'lane' => $position->lane, 'position' => $position->position];
            }
        }

        $group = $item->ageGroup;
        $enteredIds = $entries->pluck('athlete_id')->filter()->all();
        $laneCount = $item->event->venue->lane_count;

        return Inertia::render('events/ProgrammeItem', [
            'event' => ProgrammePresenter::event($event),
            'item' => ProgrammePresenter::item($item),
            'can' => [
                'entries' => $request->user()->can('entries.manage'),
                'competition' => $request->user()->can('competition.manage'),
            ],
            'entries' => $entries
                ->sortBy(fn (Entry $entry) => [$entry->status === EntryStatus::Withdrawn ? 1 : 0, $entry->seed_value === null ? 1 : 0, $entry->displayName()])
                ->values()
                ->map(fn (Entry $entry) => [
                    'id' => $entry->id,
                    'athlete_id' => $entry->athlete_id,
                    'name' => $entry->displayName(),
                    'athlete_number' => $entry->athlete?->athlete_number,
                    'school' => $entry->school->short_name ?? $entry->school->name,
                    'organisation_id' => $entry->organisation_id,
                    'bib' => $entry->athlete_id ? ($bibNumbers[$entry->athlete_id] ?? null) : null,
                    'team_name' => $entry->team_name,
                    'members' => array_map('intval', $entry->members ?? []),
                    'member_names' => collect($entry->members ?? [])->map(fn ($id) => $memberNames[(int) $id] ?? null)->filter()->values(),
                    'seed_mark' => $entry->seed_mark,
                    'status' => $entry->status->value,
                    'is_late' => $entry->is_late,
                    'placement' => $placement[$entry->id] ?? null,
                ]),
            'eligible' => $item->isRelay() ? [] : Athlete::query()
                ->with('school')
                ->where('gender', $group->gender)
                ->whereDate('dob', '>=', $group->dob_from)
                ->whereDate('dob', '<=', $group->dob_to)
                ->whereNotIn('id', $enteredIds)
                ->orderBy('last_name')->orderBy('first_name')
                ->limit(500)
                ->get()
                ->map(fn (Athlete $athlete) => [
                    'id' => $athlete->id,
                    'name' => $athlete->fullName(),
                    'athlete_number' => $athlete->athlete_number,
                    'school' => $athlete->school->short_name ?? $athlete->school->name,
                    'organisation_id' => $athlete->organisation_id,
                    'dob' => $athlete->dob->toDateString(),
                ]),
            'squadPool' => $item->isRelay() ? Athlete::query()
                ->where('gender', $group->gender)
                ->whereDate('dob', '>=', $group->dob_from)
                ->whereDate('dob', '<=', $group->dob_to)
                ->orderBy('last_name')
                ->get(['id', 'first_name', 'last_name', 'organisation_id'])
                ->map(fn (Athlete $athlete) => ['id' => $athlete->id, 'name' => $athlete->fullName(), 'organisation_id' => $athlete->organisation_id]) : [],
            'schools' => $item->isRelay() ? Organisation::query()->where('type', OrganisationType::School)->orderBy('name')->get(['id', 'name', 'short_name'])
                ->map(fn (Organisation $school) => ['value' => (string) $school->id, 'label' => $school->name]) : [],
            'round' => $round ? $this->presentRound($round, $entries->keyBy('id'), $bibNumbers) : null,
            'draw' => [
                'mode' => $round?->settings['mode'] ?? HeatBuilder::defaultMode($item),
                'lane_count' => $laneCount,
                'lanes' => $round?->settings['lanes'] ?? range(1, $laneCount),
                'max_per_unit' => $round?->settings['max_per_unit'] ?? 12,
                'qualify_by_place' => $round?->qualify_by_place,
                'qualify_by_time' => $round?->qualify_by_time,
                'started' => $item->hasStarted(),
            ],
            'field' => FieldSettings::kind($item->discipline->type) === null ? null : [
                'kind' => FieldSettings::kind($item->discipline->type),
                ...FieldSettings::rules($item->discipline->code, (array) ($round?->settings['field'] ?? [])),
            ],
            'track' => TrackSettings::isTrack($item->discipline->type)
                ? TrackSettings::rules((array) ($round?->settings['track'] ?? []))
                : null,
        ]);
    }

    /**
     * Draw (or redraw) the first round.
     */
    public function heats(Request $request, Event $event, ProgrammeItem $programmeItem, HeatBuilder $builder): RedirectResponse
    {
        $laneCount = $event->venue->lane_count;

        $data = $request->validate([
            'mode' => ['required', Rule::in([HeatBuilder::MODE_LANES, HeatBuilder::MODE_WATERFALL, HeatBuilder::MODE_FLIGHTS])],
            'lane_from' => ['required_if:mode,lanes', 'nullable', 'integer', 'min:1', "max:{$laneCount}"],
            'lane_to' => ['required_if:mode,lanes', 'nullable', 'integer', 'gte:lane_from', "max:{$laneCount}"],
            'max_per_unit' => ['exclude_if:mode,lanes', 'required', 'integer', 'min:2', 'max:40'],
            'qualify_by_place' => ['nullable', 'integer', 'min:0', 'max:8'],
            'qualify_by_time' => ['nullable', 'integer', 'min:0', 'max:16'],
        ], [
            'lane_to.gte' => __('The last lane must come after the first.'),
        ]);

        if ($programmeItem->hasStarted()) {
            throw ValidationException::withMessages(['mode' => __('This item has started, so the draw is locked.')]);
        }

        if (! $programmeItem->entries()->active()->exists()) {
            throw ValidationException::withMessages(['mode' => __('There are no entries to seed yet.')]);
        }

        $round = $builder->build($programmeItem, [
            'mode' => $data['mode'],
            'lanes' => $data['mode'] === HeatBuilder::MODE_LANES ? range((int) $data['lane_from'], (int) $data['lane_to']) : [],
            'max_per_unit' => $data['max_per_unit'] ?? null,
            'qualify_by_place' => $data['qualify_by_place'] ?? null,
            'qualify_by_time' => $data['qualify_by_time'] ?? null,
        ]);

        activity('competition')->performedOn($programmeItem)->causedBy($request->user())
            ->withProperties(['units' => $round->units->count(), 'mode' => $data['mode']])
            ->event('drawn')->log('Drew start list');

        $count = $round->units->count();
        $this->toast($data['mode'] === HeatBuilder::MODE_FLIGHTS
            ? trans_choice('{1} Drew the competition order.|[2,*] Drew :count flights.', $count)
            : trans_choice('{1} Drew the final.|[2,*] Drew :count heats.', $count));

        return back();
    }

    /**
     * Field rules for the round: attempts, the cut to the top N, and the
     * bar for vertical jumps (blueprint 05 §6).
     */
    public function fieldRules(Request $request, Event $event, ProgrammeItem $programmeItem): RedirectResponse
    {
        $programmeItem->loadMissing('discipline');
        $kind = FieldSettings::kind($programmeItem->discipline->type);
        abort_if($kind === null, 404);

        $round = $programmeItem->rounds()->first();
        if ($round === null) {
            throw ValidationException::withMessages(['rounds' => __('Draw the competition order first.')]);
        }

        $data = $request->validate($kind === FieldSettings::VERTICAL ? [
            // Typed as people say them: "1.20" m and 5 cm.
            'start_height' => ['required', 'string', 'max:10'],
            'increment' => ['required', 'integer', 'min:1', 'max:50'],
            'jump_off' => ['boolean'],
        ] : [
            'rounds' => ['required', 'integer', 'min:1', 'max:6'],
            'cut' => ['required', 'integer', 'min:1', 'lte:rounds'],
            'finalists' => ['required', 'integer', 'min:1', 'max:12'],
        ], [
            'cut.lte' => __('The cut must come on or before the last round.'),
        ]);

        if ($kind === FieldSettings::VERTICAL) {
            $start = Marks::parse((string) $data['start_height'], 'height');
            if ($start === null || $start < 500 || $start > 7000) {
                throw ValidationException::withMessages(['start_height' => __('Type the start height in metres, like 1.20.')]);
            }
            $data['start_height'] = $start;
            $data['increment'] = (int) $data['increment'] * 10;
        }

        $started = $programmeItem->hasStarted();
        $current = FieldSettings::rules($programmeItem->discipline->code, (array) ($round->settings['field'] ?? []));
        if ($started && $kind === FieldSettings::HORIZONTAL && ((int) $data['rounds'] < $current['rounds'] || (int) $data['cut'] !== $current['cut'])) {
            throw ValidationException::withMessages(['rounds' => __('The competition has started: you can add rounds, but not remove them or move the cut.')]);
        }

        $round->settings = ['field' => FieldSettings::rules($programmeItem->discipline->code, [...$current, ...$data])] + (array) $round->settings;
        $round->save();
        $round->units()->increment('seq');
        $round->units()->get()->each(fn (Unit $unit) => UnitUpdated::announce($unit));

        $this->toast(__('Field rules saved.'));

        return back();
    }

    /**
     * How the heats are hand-timed: by lane or by finishing place, and how
     * many watches per lane (blueprint 05 §7). Locked once a heat starts.
     */
    public function trackRules(Request $request, Event $event, ProgrammeItem $programmeItem): RedirectResponse
    {
        $programmeItem->loadMissing('discipline');
        abort_unless(TrackSettings::isTrack($programmeItem->discipline->type), 404);

        $round = $programmeItem->rounds()->first();
        if ($round === null) {
            throw ValidationException::withMessages(['watches' => __('Draw the heats first.')]);
        }

        $data = $request->validate([
            'mode' => ['nullable', Rule::in([TrackSettings::LANE, TrackSettings::PLACE])],
            'watches' => ['required', 'integer', 'min:1', 'max:3'],
        ]);

        if ($programmeItem->hasStarted()) {
            throw ValidationException::withMessages(['watches' => __('A heat has started, so the timing rules are locked.')]);
        }

        $round->settings = ['track' => TrackSettings::rules($data)] + (array) $round->settings;
        $round->save();
        $round->units()->increment('seq');
        $round->units()->get()->each(fn (Unit $unit) => UnitUpdated::announce($unit));

        $this->toast(__('Timing rules saved.'));

        return back();
    }

    public function clearHeats(Event $event, ProgrammeItem $programmeItem): RedirectResponse
    {
        if ($programmeItem->hasStarted()) {
            throw ValidationException::withMessages(['mode' => __('This item has started, so the draw is locked.')]);
        }

        $programmeItem->rounds()->delete();

        $this->toast(__('Start list cleared.'));

        return back();
    }

    /**
     * @param  Collection<int, Entry>  $entries
     * @param  array<int, int>  $bibs
     * @return array<string, mixed>
     */
    private function presentRound(Round $round, Collection $entries, array $bibs): array
    {
        $isField = ($round->settings['mode'] ?? null) === HeatBuilder::MODE_FLIGHTS;

        return [
            'id' => $round->id,
            'type' => $round->type->value,
            'type_label' => $round->type->label(),
            'mode' => $round->settings['mode'] ?? null,
            'qualify_by_place' => $round->qualify_by_place,
            'qualify_by_time' => $round->qualify_by_time,
            'units' => $round->units->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'number' => $unit->number,
                'label' => $round->type->unitLabel($isField, $unit->number),
                'status' => $unit->status->value,
                'status_label' => $unit->status->label(),
                'positions' => $unit->startPositions->map(function (StartPosition $position) use ($entries, $bibs) {
                    $entry = $entries->get($position->entry_id);

                    return [
                        'entry_id' => $position->entry_id,
                        'lane' => $position->lane,
                        'position' => $position->position,
                        'name' => $entry?->displayName(),
                        'school' => $entry ? ($entry->school->short_name ?? $entry->school->name) : null,
                        'bib' => $entry?->athlete_id ? ($bibs[$entry->athlete_id] ?? null) : null,
                        'seed_mark' => $entry?->seed_mark,
                        'withdrawn' => $entry?->status === EntryStatus::Withdrawn,
                    ];
                })->values(),
            ])->values(),
        ];
    }
}
