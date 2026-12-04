<?php

namespace App\Http\Controllers\Setup;

use App\Enums\EventType;
use App\Enums\VenueAreaType;
use App\Http\Controllers\Controller;
use App\Models\EventDefinition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The catalogue of athletics events a meet can offer (blueprint §7.1).
 */
class EventDefinitionController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('setup/Events', [
            'events' => EventDefinition::query()->orderBy('sort')->orderBy('code')->get()
                ->map(fn (EventDefinition $event) => [
                    'id' => $event->id,
                    'code' => $event->code,
                    'name' => $event->name,
                    'type' => $event->type->value,
                    'type_label' => $event->type->label(),
                    'unit' => $event->type->unit(),
                    'area_type' => $event->area_type?->value,
                    'area_label' => $event->area_type?->label(),
                    'wind_required' => $event->wind_required,
                    'relay_legs' => $event->relay_legs,
                    'sort' => $event->sort,
                    'is_active' => $event->is_active,
                ]),
            'types' => EventType::options(),
            'areaTypes' => VenueAreaType::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        EventDefinition::query()->create($this->validated($request));

        $this->toast(__('Event added to the catalogue.'));

        return back();
    }

    public function update(Request $request, EventDefinition $eventDefinition): RedirectResponse
    {
        $eventDefinition->update($this->validated($request, $eventDefinition));

        $this->toast(__('Event saved.'));

        return back();
    }

    public function destroy(EventDefinition $eventDefinition): RedirectResponse
    {
        $eventDefinition->delete();

        $this->toast(__(':code removed from the catalogue.', ['code' => $eventDefinition->code]));

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?EventDefinition $ignore = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:16', 'regex:/^[A-Za-z0-9x.]+$/', Rule::unique('event_definitions')->ignore($ignore?->id)],
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::enum(EventType::class)],
            'area_type' => ['nullable', Rule::enum(VenueAreaType::class)],
            'wind_required' => ['required', 'boolean'],
            'relay_legs' => ['nullable', 'required_if:type,relay', 'integer', 'between:2,8'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['required', 'boolean'],
        ], [
            'code.regex' => __('Use letters, numbers, "x" and "." only (for example 4x100m).'),
        ]);

        if ($data['type'] !== EventType::Relay->value) {
            $data['relay_legs'] = null;
        }

        $data['sort'] ??= 0;

        return $data;
    }
}
