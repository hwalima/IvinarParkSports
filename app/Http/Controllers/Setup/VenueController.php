<?php

namespace App\Http\Controllers\Setup;

use App\Enums\VenueAreaType;
use App\Http\Controllers\Controller;
use App\Models\Venue;
use App\Models\VenueArea;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The arena itself: lanes, field areas, call room, gates (blueprint §7.1).
 */
class VenueController extends Controller
{
    public function show(): Response
    {
        $venue = Venue::query()->with('areas')->withCount('meets')->firstOrFail();

        return Inertia::render('setup/Venue', [
            'venue' => [
                'id' => $venue->id,
                'name' => $venue->name,
                'short_name' => $venue->short_name,
                'lane_count' => $venue->lane_count,
                'timezone' => $venue->timezone,
                'address' => $venue->address,
                'notes' => $venue->notes,
                'meets_count' => $venue->meets_count,
            ],
            'areas' => $venue->areas->map(fn (VenueArea $area) => [
                'id' => $area->id,
                'type' => $area->type->value,
                'type_label' => $area->type->label(),
                'name' => $area->name,
                'sort' => $area->sort,
                'is_active' => $area->is_active,
            ]),
            'areaTypes' => VenueAreaType::options(),
        ]);
    }

    public function update(Request $request, Venue $venue): RedirectResponse
    {
        $venue->update($request->validate([
            'name' => ['required', 'string', 'max:255'],
            'short_name' => ['nullable', 'string', 'max:32'],
            'lane_count' => ['required', 'integer', 'between:4,10'],
            'timezone' => ['required', 'timezone:all'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]));

        $this->toast(__('Venue saved.'));

        return back();
    }

    public function storeArea(Request $request, Venue $venue): RedirectResponse
    {
        $venue->areas()->create($this->validatedArea($request, $venue));

        $this->toast(__('Area added.'));

        return back();
    }

    public function updateArea(Request $request, Venue $venue, VenueArea $area): RedirectResponse
    {
        $area->update($this->validatedArea($request, $venue, $area));

        $this->toast(__('Area saved.'));

        return back();
    }

    public function destroyArea(Venue $venue, VenueArea $area): RedirectResponse
    {
        $area->delete();

        $this->toast(__('Area removed.'));

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedArea(Request $request, Venue $venue, ?VenueArea $ignore = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('venue_areas')->where('venue_id', $venue->id)->ignore($ignore?->id)],
            'type' => ['required', Rule::enum(VenueAreaType::class)],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['required', 'boolean'],
        ]);
        $data['sort'] ??= 0;

        return $data;
    }
}
