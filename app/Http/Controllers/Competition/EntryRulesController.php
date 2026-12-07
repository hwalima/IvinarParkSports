<?php

namespace App\Http\Controllers\Competition;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Entry rules for one meet (blueprint 05 §3), kept in the event's settings.
 */
class EntryRulesController extends Controller
{
    public function update(Request $request, Event $event): RedirectResponse
    {
        $rules = $request->validate([
            'per_school_per_item' => ['required', 'integer', 'min:1', 'max:20'],
            'items_per_athlete' => ['required', 'integer', 'min:1', 'max:10'],
            'relay_reserves' => ['required', 'integer', 'min:0', 'max:6'],
            'bib_start' => ['required', 'integer', 'min:1', 'max:90000'],
        ]);

        $event->update(['settings' => array_merge($event->settings ?? [], [
            'entries' => array_map('intval', $rules),
        ])]);

        $this->toast(__('Entry rules saved.'));

        return back();
    }
}
