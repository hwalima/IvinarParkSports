<?php

namespace App\Http\Controllers\Competition;

use App\Enums\AssignmentRole;
use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Device;
use App\Models\HandTime;
use App\Models\Performance;
use App\Models\StartSignal;
use App\Models\Unit;
use App\Models\User;
use App\Results\FieldResults;
use App\Results\FieldSettings;
use App\Results\TrackResults;
use App\Results\TrackSettings;
use App\Services\Officials\Assignments;
use App\Services\Officials\DeviceRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Takes a batch from any pad's outbox (blueprint 04 §4): field attempts go
 * to FieldResults, starts, watches and codes to TrackResults. Each change
 * gets its own answer, so one refused change never blocks the rest.
 *
 * Before a new change is applied, the device must not be revoked and the
 * official must be the assigned writer for that kind of change (04 §2,
 * 05 §11). A change already stored is answered as a duplicate as before,
 * so a pad that re-sends after losing an answer is never told "not saved"
 * for something that was saved.
 */
class ResultsSyncController extends Controller
{
    public function __invoke(Request $request, FieldResults $field, TrackResults $track, DeviceRegistry $devices, Assignments $assignments): JsonResponse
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
        $clientId = $data['client_id'] ?? null;
        $device = $devices->forSync($request, $user, $clientId);

        if ($device?->isRevoked()) {
            return $this->revoked($request, $items);
        }

        $units = Unit::query()
            ->with('round.programmeItem.discipline')
            ->whereKey(array_unique(array_map(fn (array $item) => (int) $item['unit'], $items)))
            ->get()
            ->keyBy('id');
        $stored = $this->stored($items);
        $answers = [];
        $seqs = [];

        foreach ($items as $item) {
            $unit = $units->get((int) $item['unit']);
            $type = $unit?->round->programmeItem->discipline->type;
            $isNew = ! in_array(strtolower((string) ($item['uuid'] ?? '')), $stored, true);
            $refusal = $unit !== null && $type !== null && $isNew ? $this->refusal($assignments, $unit, $item, $user, $device, TrackSettings::isTrack($type)) : null;

            $answer = match (true) {
                $type === null => ['uuid' => $item['uuid'] ?? null, 'status' => FieldResults::REJECTED, 'message' => 'That heat or flight does not exist.'],
                $refusal !== null => ['uuid' => $item['uuid'] ?? null, 'status' => FieldResults::REJECTED, 'message' => $refusal],
                TrackSettings::isTrack($type) => $track->apply($unit, $item, $user, $clientId, $device?->id),
                FieldSettings::kind($type) !== null && $user->can('results.enter-field') => $field->apply($unit, $item, $user, $clientId, $device?->id),
                default => ['uuid' => $item['uuid'] ?? null, 'status' => FieldResults::REJECTED, 'message' => 'Your role cannot make this change.'],
            };

            if ($unit !== null && isset($answer['seq'])) {
                $seqs[$unit->id] = $answer['seq'];
            }
            $answers[] = $answer;
        }

        return response()->json(['results' => $answers, 'seqs' => (object) $seqs]);
    }

    /**
     * Which roles may make this change, and whether this user holds one.
     *
     * @param  array<string, mixed>  $item
     */
    private function refusal(Assignments $assignments, Unit $unit, array $item, User $user, ?Device $device, bool $track): ?string
    {
        $type = $item['type'] ?? null;

        if (! $track) {
            return $assignments->check($unit, AssignmentRole::Recorder, $user, $device);
        }

        if ($type === 'stop') {
            return $assignments->check(
                $unit, AssignmentRole::Timekeeper, $user, $device,
                is_numeric($item['target_no'] ?? null) ? (int) $item['target_no'] : null,
                is_numeric($item['watch_no'] ?? null) ? (int) $item['watch_no'] : null,
            );
        }

        $roles = match ($type) {
            'start', 'recall' => [AssignmentRole::Starter],
            // The starter marks false starts and DNS; the desk the rest.
            'athlete' => [AssignmentRole::Starter, AssignmentRole::ChiefTimekeeper],
            default => [AssignmentRole::ChiefTimekeeper],
        };

        $first = null;
        foreach ($roles as $role) {
            $why = $assignments->check($unit, $role, $user, $device);
            if ($why === null) {
                return null;
            }
            $first ??= $why;
        }

        return $first;
    }

    /**
     * Uuids of these changes that are already stored.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<string>
     */
    private function stored(array $items): array
    {
        $uuids = array_values(array_filter(array_map(fn (array $item) => is_string($item['uuid'] ?? null) ? strtolower($item['uuid']) : null, $items)));
        if ($uuids === []) {
            return [];
        }

        $found = [];
        foreach ([Attempt::class, StartSignal::class, HandTime::class, Performance::class] as $model) {
            array_push($found, ...$model::query()->whereIn('uuid', $uuids)->pluck('uuid')->map(fn ($uuid) => strtolower((string) $uuid))->all());
        }

        return $found;
    }

    /**
     * A revoked device: refuse everything and sign the session out. The
     * changes stay in the phone's outbox, marked refused, for the referee.
     *
     * @param  list<array<string, mixed>>  $items
     */
    private function revoked(Request $request, array $items): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $message = 'This device was revoked. Nothing more is accepted from it.';

        return response()->json([
            'results' => array_map(fn (array $item) => ['uuid' => $item['uuid'] ?? null, 'status' => FieldResults::REJECTED, 'message' => $message], $items),
            'seqs' => (object) [],
            'revoked' => true,
        ]);
    }
}
