<?php

namespace App\Http\Controllers\Setup;

use App\Enums\Gender;
use App\Enums\MeetLevel;
use App\Enums\MeetStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Setup\MeetRequest;
use App\Models\AgeGroup;
use App\Models\Meet;
use App\Models\MeetSession;
use App\Models\Venue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MeetController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $level = $request->string('level')->toString();

        $meets = Meet::query()
            ->with('venue:id,name')
            ->withCount(['sessions', 'ageGroups'])
            ->when($search !== '', fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->when(in_array($level, MeetLevel::values(), true), fn ($query) => $query->where('level', $level))
            ->orderBy('starts_on')
            ->get()
            ->map(fn (Meet $meet) => $this->present($meet) + [
                'sessions_count' => $meet->sessions_count,
                'age_groups_count' => $meet->age_groups_count,
            ]);

        return Inertia::render('setup/meets/Index', [
            'meets' => $meets,
            'filters' => ['search' => $search, 'level' => $level],
            'options' => $this->options(),
        ]);
    }

    public function store(MeetRequest $request): RedirectResponse
    {
        $meet = Meet::query()->create($request->validated());

        $this->toast(__('Meet created. Add its sessions and age groups next.'));

        return to_route('setup.meets.show', $meet);
    }

    public function show(Meet $meet): Response
    {
        $meet->load(['venue:id,name,lane_count', 'sessions', 'ageGroups']);

        return Inertia::render('setup/meets/Show', [
            'meet' => $this->present($meet),
            'sessions' => $meet->sessions->map(fn (MeetSession $session) => [
                'id' => $session->id,
                'name' => $session->name,
                'starts_at' => $session->starts_at->format('Y-m-d\TH:i'),
                'ends_at' => $session->ends_at->format('Y-m-d\TH:i'),
            ]),
            'ageGroups' => $meet->ageGroups->map(fn (AgeGroup $group) => [
                'id' => $group->id,
                'code' => $group->code,
                'gender' => $group->gender->value,
                'label' => $group->label(),
                'dob_from' => $group->dob_from->toDateString(),
                'dob_to' => $group->dob_to->toDateString(),
                'sort' => $group->sort,
            ]),
            'options' => $this->options(),
        ]);
    }

    public function update(MeetRequest $request, Meet $meet): RedirectResponse
    {
        $meet->update($request->validated());

        $this->toast(__('Meet details saved.'));

        return back();
    }

    public function destroy(Meet $meet): RedirectResponse
    {
        $meet->delete();

        $this->toast(__(':name was deleted.', ['name' => $meet->name]));

        return to_route('setup.meets.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Meet $meet): array
    {
        return [
            'id' => $meet->id,
            'name' => $meet->name,
            'level' => $meet->level->value,
            'level_label' => $meet->level->label(),
            'status' => $meet->status->value,
            'status_label' => $meet->status->label(),
            'starts_on' => $meet->starts_on->toDateString(),
            'ends_on' => $meet->ends_on->toDateString(),
            'entry_deadline' => $meet->entry_deadline?->format('Y-m-d\TH:i'),
            'notes' => $meet->notes,
            'venue_id' => $meet->venue_id,
            'venue_name' => $meet->venue->name,
            'competition_year' => $meet->competitionYear(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function options(): array
    {
        return [
            'levels' => MeetLevel::options(),
            'statuses' => MeetStatus::options(),
            'genders' => Gender::options(),
            'venues' => Venue::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (Venue $venue) => ['value' => (string) $venue->id, 'label' => $venue->name])
                ->all(),
        ];
    }
}
