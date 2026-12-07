<?php

namespace App\Http\Controllers\Live;

use App\Enums\DisplayLayout;
use App\Http\Controllers\Controller;
use App\Live\LiveFeed;
use App\Live\PublicUnit;
use App\Models\Display;
use App\Models\Event;
use App\Models\Unit;
use App\Results\TrackSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Broadcast console (blueprint 07 §1): every screen at the venue, what
 * it shows, and a one-tap switch between layouts.
 */
class DisplayController extends Controller
{
    public function index(): Response
    {
        $events = LiveFeed::publicEvents()
            ->whereDate('ends_on', '>=', now()->subDays(14))
            ->orderByDesc('starts_on')
            ->limit(20)
            ->get(['id', 'name', 'status', 'starts_on']);

        $units = Unit::query()
            ->with('round.programmeItem.discipline', 'round.programmeItem.ageGroup', 'round.units')
            ->whereHas('round.programmeItem', fn ($query) => $query->whereIn('event_id', $events->pluck('id')))
            ->get()
            ->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'event_id' => $unit->round->programmeItem->event_id,
                'title' => $unit->round->programmeItem->title(),
                'label' => $unit->round->units->count() > 1
                    ? $unit->round->type->unitLabel(! TrackSettings::isTrack($unit->round->programmeItem->discipline->type), $unit->number)
                    : null,
                'stage' => PublicUnit::stage($unit->status),
                'status_label' => $unit->status->label(),
                'scheduled_at' => ($unit->scheduled_at ?? $unit->round->programmeItem->scheduled_at)?->format('Y-m-d\TH:i'),
            ])
            ->sortBy([['scheduled_at', 'asc'], ['title', 'asc']])
            ->values();

        $current = LiveFeed::currentEvent();

        return Inertia::render('displays/Index', [
            'displays' => Display::query()->with('event:id,name', 'unit')->orderBy('name')->get()->map(fn (Display $display) => $this->present($display))->values(),
            'events' => $events->map(fn (Event $event) => ['id' => $event->id, 'name' => $event->name, 'status_label' => $event->status->label()])->values(),
            'units' => $units,
            'current_event' => $current ? ['id' => $current->id, 'name' => $current->name] : null,
            'layouts' => collect(DisplayLayout::cases())->map(fn (DisplayLayout $layout) => [
                'value' => $layout->value,
                'label' => $layout->label(),
                'description' => $layout->description(),
            ])->values(),
            'defaults' => Display::DEFAULTS,
            'reverb' => LiveFeed::reverb(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $display = Display::query()->create($this->validated($request));

        $this->toast(__(':name is ready. Open its link on the screen.', ['name' => $display->name]));

        return back();
    }

    public function update(Request $request, Display $display): RedirectResponse
    {
        $display->update($this->validated($request, $display));

        $this->toast(__(':name updated.', ['name' => $display->name]));

        return back();
    }

    /**
     * The quick switch on each screen's card: layout, unit and the
     * night/transparent toggles, without opening the full form.
     */
    public function switch(Request $request, Display $display): RedirectResponse
    {
        $data = $request->validate([
            'layout' => ['sometimes', Rule::enum(DisplayLayout::class)],
            'unit_id' => ['sometimes', 'nullable', 'integer', 'exists:units,id'],
            'night' => ['sometimes', 'boolean'],
            'transparent' => ['sometimes', 'boolean'],
            'message' => ['sometimes', 'nullable', 'string', 'max:160'],
        ]);

        if (array_key_exists('layout', $data)) {
            $display->layout = DisplayLayout::from($data['layout']);
        }
        if (array_key_exists('unit_id', $data)) {
            $display->unit_id = $data['unit_id'];
            if ($data['unit_id'] !== null && ! array_key_exists('layout', $data)) {
                $display->layout = DisplayLayout::Unit;
            }
        }

        $options = $display->settings();
        foreach (['night', 'transparent'] as $flag) {
            if (array_key_exists($flag, $data)) {
                $options[$flag] = (bool) $data[$flag];
            }
        }
        if (array_key_exists('message', $data)) {
            $options['message'] = (string) $data['message'];
        }
        $display->options = $options;
        $display->save();

        $this->toast(__(':name: :layout.', ['name' => $display->name, 'layout' => $display->layout->label()]));

        return back();
    }

    /**
     * A new link for a screen whose old one got out, or one being retired.
     */
    public function token(Display $display): RedirectResponse
    {
        $display->token = Display::newToken();
        $display->save();

        $this->toast(__('New link for :name. Open it on the screen again.', ['name' => $display->name]), 'warning');

        return back();
    }

    public function destroy(Display $display): RedirectResponse
    {
        $name = $display->name;
        $display->delete();

        $this->toast(__(':name removed.', ['name' => $name]));

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Display $display = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('displays', 'name')->ignore($display?->id)],
            'event_id' => ['nullable', 'integer', 'exists:events,id'],
            'layout' => ['required', Rule::enum(DisplayLayout::class)],
            'unit_id' => ['nullable', 'integer', 'exists:units,id', Rule::requiredIf($request->input('layout') === DisplayLayout::Unit->value)],
            'width' => ['required', 'integer', 'min:320', 'max:7680'],
            'height' => ['required', 'integer', 'min:160', 'max:4320'],
            'options' => ['array'],
            'options.night' => ['boolean'],
            'options.transparent' => ['boolean'],
            'options.show_clock' => ['boolean'],
            'options.rotate_seconds' => ['integer', 'min:4', 'max:120'],
            'options.rows' => ['integer', 'min:3', 'max:8'],
            'options.message' => ['nullable', 'string', 'max:160'],
        ], [
            'unit_id.required' => __('Pick the heat or flight this screen should stay on.'),
        ]);

        $data['options'] = array_intersect_key([...Display::DEFAULTS, ...($data['options'] ?? [])], Display::DEFAULTS);
        $data['options']['message'] = (string) ($data['options']['message'] ?? '');

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Display $display): array
    {
        return [
            'id' => $display->id,
            'name' => $display->name,
            'url' => route('screen.show', $display->token),
            'event' => $display->event ? ['id' => $display->event->id, 'name' => $display->event->name] : null,
            'event_id' => $display->event_id,
            'layout' => $display->layout->value,
            'layout_label' => $display->layout->label(),
            'unit_id' => $display->unit_id,
            'width' => $display->width,
            'height' => $display->height,
            'options' => $display->settings(),
            'version' => $display->version,
            'last_seen_at' => $display->last_seen_at?->toIso8601String(),
            'online' => $display->last_seen_at !== null && $display->last_seen_at->gt(now()->subMinutes(2)),
        ];
    }
}
