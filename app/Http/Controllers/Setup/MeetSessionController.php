<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Models\Meet;
use App\Models\MeetSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MeetSessionController extends Controller
{
    public function store(Request $request, Meet $meet): RedirectResponse
    {
        $meet->sessions()->create($this->validated($request, $meet));

        $this->toast(__('Session added.'));

        return back();
    }

    public function update(Request $request, Meet $meet, MeetSession $session): RedirectResponse
    {
        $session->update($this->validated($request, $meet));

        $this->toast(__('Session saved.'));

        return back();
    }

    public function destroy(Meet $meet, MeetSession $session): RedirectResponse
    {
        $session->delete();

        $this->toast(__('Session removed.'));

        return back();
    }

    /**
     * Sessions must fall on the meet's days.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, Meet $meet): array
    {
        $first = $meet->starts_on->toDateString().' 00:00';
        $last = $meet->ends_on->toDateString().' 23:59';

        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'starts_at' => ['required', 'date', "after_or_equal:{$first}", "before_or_equal:{$last}"],
            'ends_at' => ['required', 'date', 'after:starts_at', "before_or_equal:{$last}"],
        ], [
            'starts_at.after_or_equal' => __('The session must be on one of the meet days.'),
            'starts_at.before_or_equal' => __('The session must be on one of the meet days.'),
            'ends_at.before_or_equal' => __('The session must end on one of the meet days.'),
        ]);
    }
}
