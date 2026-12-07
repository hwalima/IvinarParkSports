<?php

namespace App\Http\Controllers\Competition;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventAthlete;
use App\Services\Entries\BibAllocator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bib numbers (blueprint 05 §3): hand out, change one, print.
 */
class BibController extends Controller
{
    public function store(Event $event, BibAllocator $bibs): RedirectResponse
    {
        $count = $bibs->allocate($event);

        $this->toast($count
            ? trans_choice('{1} Gave out 1 bib.|[2,*] Gave out :count bibs.', $count)
            : __('Everyone entered already has a bib.'), $count ? 'success' : 'info');

        return back();
    }

    /**
     * Give one athlete a specific bib (e.g. a spare after a torn bib).
     */
    public function update(Request $request, Event $event, BibAllocator $bibs): RedirectResponse
    {
        $data = $request->validate([
            'athlete_id' => ['required', 'integer'],
            'bib' => ['required', 'integer', 'min:1', 'max:99999'],
        ]);

        if (! $bibs->participantIds($event)->contains((int) $data['athlete_id'])) {
            throw ValidationException::withMessages(['bib' => __('That athlete is not entered in this event.')]);
        }

        $taken = $event->eventAthletes()->where('bib', $data['bib'])->where('athlete_id', '!=', $data['athlete_id'])->exists();

        if ($taken) {
            throw ValidationException::withMessages(['bib' => __('Bib :bib is already taken.', ['bib' => $data['bib']])]);
        }

        $event->eventAthletes()->updateOrCreate(['athlete_id' => $data['athlete_id']], ['bib' => $data['bib']]);

        $this->toast(__('Bib :bib saved.', ['bib' => $data['bib']]));

        return back();
    }

    /**
     * One bib per A5 landscape page, ready to print and pin on.
     */
    public function print(Request $request, Event $event): Response
    {
        $schoolId = $request->integer('school') ?: null;

        $rows = $event->eventAthletes()
            ->whereNotNull('bib')
            ->with('athlete.school')
            ->when($schoolId, fn ($query) => $query->whereHas('athlete', fn ($q) => $q->where('organisation_id', $schoolId)))
            ->orderBy('bib')
            ->get();

        abort_if($rows->isEmpty(), 404, __('Give out bibs first.'));

        return Pdf::loadView('pdf.bibs', [
            'event' => $event,
            'bibs' => $rows->map(fn (EventAthlete $row) => [
                'bib' => $row->bib,
                'name' => $row->athlete->fullName(),
                'school' => $row->athlete->school->name ?? '',
                'colour' => $row->athlete->school->primary_colour ?? '#0a0a0a',
            ])->all(),
        ])->setPaper('a5', 'landscape')->stream('bibs.pdf');
    }
}
