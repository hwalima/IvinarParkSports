<?php

namespace App\Http\Controllers\Events;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EventSessionController extends Controller
{
    public function store(Request $request, Event $event): RedirectResponse
    {
        $event->sessions()->create($this->validated($request, $event));

        $this->toast(__('Session added.'));

        return back();
    }

    public function update(Request $request, Event $event, EventSession $session): RedirectResponse
    {
        $session->update($this->validated($request, $event));

        $this->toast(__('Session saved.'));

        return back();
    }

    public function destroy(Event $event, EventSession $session): RedirectResponse
    {
        $session->delete();

        $this->toast(__('Session removed.'));

        return back();
    }

    /**
     * Sessions must fall on the event's days.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, Event $event): array
    {
        $first = $event->starts_on->toDateString().' 00:00';
        $last = $event->ends_on->toDateString().' 23:59';

        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'starts_at' => ['required', 'date', "after_or_equal:{$first}", "before_or_equal:{$last}"],
            'ends_at' => ['required', 'date', 'after:starts_at', "before_or_equal:{$last}"],
        ], [
            'starts_at.after_or_equal' => __('The session must be on one of the event days.'),
            'starts_at.before_or_equal' => __('The session must be on one of the event days.'),
            'ends_at.before_or_equal' => __('The session must end on one of the event days.'),
        ]);
    }
}
