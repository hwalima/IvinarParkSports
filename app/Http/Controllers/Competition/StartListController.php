<?php

namespace App\Http\Controllers\Competition;

use App\Enums\EntryStatus;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\ProgrammeItem;
use App\Models\Round;
use App\Services\Competition\HeatBuilder;
use App\Services\Entries\BibAllocator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Printable start lists (blueprint 05 §4): one item, or every drawn item in
 * a session or the whole meet, in programme order.
 */
class StartListController extends Controller
{
    public function item(Event $event, ProgrammeItem $programmeItem, BibAllocator $bibs): Response
    {
        $sheets = $this->sheets(new Collection([$programmeItem]), $bibs->bibs($event));
        abort_if($sheets === [], 404, __('Draw the start list first.'));

        return $this->pdf($event, $sheets, Str::slug($programmeItem->load('discipline', 'ageGroup')->title()));
    }

    public function event(Request $request, Event $event, BibAllocator $bibs): Response
    {
        $sessionId = $request->integer('session') ?: null;

        $items = $event->programmeItems()
            ->when($sessionId, fn ($query) => $query->where('event_session_id', $sessionId))
            ->whereHas('rounds')
            ->get();

        $sheets = $this->sheets($items, $bibs->bibs($event));
        abort_if($sheets === [], 404, __('No start lists have been drawn yet.'));

        return $this->pdf($event, $sheets, 'start-lists');
    }

    /**
     * @param  Collection<int, ProgrammeItem>  $items
     * @param  array<int, int>  $bibs
     * @return list<array<string, mixed>>
     */
    private function sheets(Collection $items, array $bibs): array
    {
        $items->load('discipline', 'ageGroup', 'session', 'space', 'rounds.units.startPositions.entry.athlete', 'rounds.units.startPositions.entry.school');

        return array_values($items
            ->sortBy(fn (ProgrammeItem $item) => sprintf('%s|%05d|%05d', $item->scheduled_at?->format('Y-m-d H:i') ?? '9999', $item->discipline->sort, $item->ageGroup->sort))
            ->flatMap(fn (ProgrammeItem $item) => $item->rounds->map(fn (Round $round) => $this->sheet($item, $round, $bibs)))
            ->all());
    }

    /**
     * @param  array<int, int>  $bibs
     * @return array<string, mixed>
     */
    private function sheet(ProgrammeItem $item, Round $round, array $bibs): array
    {
        $mode = $round->settings['mode'] ?? HeatBuilder::MODE_LANES;
        $isField = $mode === HeatBuilder::MODE_FLIGHTS;

        return [
            'title' => $item->title(),
            'round' => $round->type->label(),
            'mode' => $mode,
            'when' => $item->scheduled_at?->format('D j M, H:i'),
            'session' => $item->session?->name,
            'space' => $item->space?->name,
            'qualify' => $round->qualify_by_place || $round->qualify_by_time
                ? __('Qualify: first :place in each heat (Q) and the next :time fastest (q).', ['place' => (int) $round->qualify_by_place, 'time' => (int) $round->qualify_by_time])
                : null,
            'units' => $round->units->map(fn ($unit) => [
                'label' => $round->type->unitLabel($isField, $unit->number),
                'rows' => $unit->startPositions->map(fn ($position) => [
                    'slot' => $position->lane ?? $position->position,
                    'bib' => $position->entry->athlete_id ? ($bibs[$position->entry->athlete_id] ?? null) : null,
                    'name' => $position->entry->displayName(),
                    'school' => $position->entry->school->name,
                    'seed' => $position->entry->seed_mark,
                    'withdrawn' => $position->entry->status === EntryStatus::Withdrawn,
                ])->all(),
            ])->all(),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $sheets
     */
    private function pdf(Event $event, array $sheets, string $name): Response
    {
        return Pdf::loadView('pdf.start-lists', [
            'event' => $event,
            'sheets' => $sheets,
            'printedAt' => now()->format('j M Y, H:i'),
        ])->setPaper('a4')->stream("{$name}.pdf");
    }
}
