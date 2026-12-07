<?php

namespace App\Http\Controllers\Competition;

use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Models\User;
use App\Results\FieldResults;
use App\Results\FieldSettings;
use App\Results\TrackResults;
use App\Results\TrackSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Takes a batch from any pad's outbox (blueprint 04 §4): field attempts go
 * to FieldResults, starts, watches and codes to TrackResults. Each change
 * gets its own answer, so one refused change never blocks the rest.
 */
class ResultsSyncController extends Controller
{
    public function __invoke(Request $request, FieldResults $field, TrackResults $track): JsonResponse
    {
        $data = $request->validate([
            'client_id' => ['nullable', 'string', 'max:64'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*' => ['array'],
            'items.*.unit' => ['required', 'integer'],
        ]);

        /** @var User $user */
        $user = $request->user();
        // Validated data keeps only keys with rules; each change carries more.
        /** @var list<array<string, mixed>> $items */
        $items = array_values((array) $request->input('items'));
        $units = Unit::query()
            ->with('round.programmeItem.discipline')
            ->whereKey(array_unique(array_map(fn (array $item) => (int) $item['unit'], $items)))
            ->get()
            ->keyBy('id');
        $clientId = $data['client_id'] ?? null;
        $answers = [];
        $seqs = [];

        foreach ($items as $item) {
            $unit = $units->get((int) $item['unit']);
            $type = $unit?->round->programmeItem->discipline->type;

            $answer = match (true) {
                $type === null => ['uuid' => $item['uuid'] ?? null, 'status' => FieldResults::REJECTED, 'message' => 'That heat or flight does not exist.'],
                TrackSettings::isTrack($type) => $track->apply($unit, $item, $user, $clientId),
                FieldSettings::kind($type) !== null && $user->can('results.enter-field') => $field->apply($unit, $item, $user, $clientId),
                default => ['uuid' => $item['uuid'] ?? null, 'status' => FieldResults::REJECTED, 'message' => 'Your role cannot make this change.'],
            };

            if ($unit !== null && isset($answer['seq'])) {
                $seqs[$unit->id] = $answer['seq'];
            }
            $answers[] = $answer;
        }

        return response()->json(['results' => $answers, 'seqs' => (object) $seqs]);
    }
}
