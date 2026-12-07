<?php

namespace App\Live;

use App\Enums\UnitStatus;
use App\Models\Attempt;
use App\Models\Performance;
use App\Models\Unit;
use App\Results\FieldResults;
use App\Results\FieldSettings;
use App\Results\TrackResults;
use App\Results\TrackSettings;
use App\Support\Marks;

/**
 * What the public may see of a heat or flight: names, schools, places and
 * marks, already formatted, for scoreboards and the public portal. Watch
 * readings, notes and who entered what stay with the officials.
 */
final class PublicUnit
{
    /** How long after the gun the race clock keeps running on screens. */
    public const CLOCK_MINUTES = 30;

    public function __construct(
        private readonly TrackResults $track,
        private readonly FieldResults $field,
    ) {}

    /**
     * upcoming → live → provisional → official → final.
     */
    public static function stage(UnitStatus $status): string
    {
        return match ($status) {
            UnitStatus::Scheduled, UnitStatus::CallRoomOpen, UnitStatus::CallRoomClosed => 'upcoming',
            UnitStatus::InProgress, UnitStatus::AwaitingPhotoFinish => 'live',
            UnitStatus::Provisional => 'provisional',
            UnitStatus::Official, UnitStatus::UnderProtest => 'official',
            UnitStatus::Final, UnitStatus::Published => 'final',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Unit $unit): array
    {
        $unit->loadMissing('round.programmeItem.discipline', 'round.programmeItem.ageGroup', 'round.programmeItem.event', 'round.programmeItem.space', 'round.units');

        return TrackSettings::isTrack($unit->round->programmeItem->discipline->type)
            ? $this->presentTrack($unit)
            : $this->presentField($unit);
    }

    /**
     * @return array<string, mixed>
     */
    private function header(Unit $unit, string $kind): array
    {
        $item = $unit->round->programmeItem;
        $count = $unit->round->units->count();
        $label = $unit->round->type->unitLabel($kind === 'field', $unit->number);

        return [
            'id' => $unit->id,
            'seq' => $unit->seq,
            'status' => $unit->status->value,
            'status_label' => $unit->status->label(),
            'stage' => self::stage($unit->status),
            'kind' => $kind,
            'title' => $item->title(),
            'discipline' => ['code' => $item->discipline->code, 'name' => $item->discipline->name],
            'age_group' => $item->ageGroup->label(),
            'label' => $count > 1 && ! str_starts_with($label, 'Final') ? "{$label} of {$count}" : $label,
            'event' => ['id' => $item->event->id, 'name' => $item->event->name],
            'space' => $item->space?->name,
            'scheduled_at' => ($unit->scheduled_at ?? $item->scheduled_at)?->format('Y-m-d\TH:i'),
            'protest_until' => $unit->status === UnitStatus::Official ? $unit->protest_until?->toIso8601String() : null,
            'item_id' => $item->id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentTrack(Unit $unit): array
    {
        $snapshot = $this->track->snapshot($unit);
        $athletes = collect((array) $snapshot['athletes'])->keyBy('id');
        $schools = $this->schools($unit);
        // A running clock only means something just after the gun: a heat
        // left open for ages would otherwise count up for hours.
        $started = $snapshot['start'] !== null
            && $snapshot['start']['at'] >= (now()->getTimestampMs() - self::CLOCK_MINUTES * 60_000);

        $rows = [];
        foreach ($snapshot['results'] as $result) {
            $athlete = $athletes->get($result['athlete']);
            if ($athlete === null || $athlete['withdrawn']) {
                continue;
            }

            $status = $result['status'];
            $rows[] = [
                'key' => $result['athlete'],
                'place' => $result['place'],
                'lane' => $result['lane'],
                'order' => $athlete['position'],
                'bib' => $athlete['bib'],
                'name' => $athlete['name'],
                'school' => $athlete['school'],
                'colour' => $schools[$result['athlete']] ?? null,
                'mark' => $status === Performance::OK ? self::tenths($result['time']) : strtoupper($status),
                'status' => $status,
                'series' => [],
            ];
        }

        // Until anyone has a time, the start list in lane order; then by
        // place, with DNF, DQ and DNS after the placed athletes.
        $timed = array_filter($rows, fn (array $row) => $row['mark'] !== null || $row['status'] !== Performance::OK);
        $rank = [Performance::OK => 0, Performance::DNF => 1, Performance::DQ => 2, Performance::DNS => 3];
        usort($rows, fn (array $a, array $b) => $timed === []
            ? [$a['lane'] ?? 99, $a['order']] <=> [$b['lane'] ?? 99, $b['order']]
            : [$a['place'] ?? 999, $rank[$a['status']] ?? 9, $a['lane'] ?? 99, $a['order']] <=> [$b['place'] ?? 999, $rank[$b['status']] ?? 9, $b['lane'] ?? 99, $b['order']]);

        $wind = $snapshot['wind'];

        return [
            'unit' => $this->header($unit, 'track'),
            'start' => $started && self::stage($unit->status) === 'live' ? ['at' => $snapshot['start']['at']] : null,
            'wind' => $wind,
            'wind_assisted' => $wind !== null && (float) $wind > 2.0,
            'has_results' => $timed !== [],
            'rows' => $rows,
            'current' => null,
            'round' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentField(Unit $unit): array
    {
        $snapshot = $this->field->snapshot($unit);
        $settings = $snapshot['settings'];
        $vertical = $settings['kind'] === FieldSettings::VERTICAL;
        $athletes = collect((array) $snapshot['athletes'])->keyBy('id');
        $schools = $this->schools($unit);
        $attempts = collect((array) $snapshot['attempts'])->reject(fn (array $a) => $a['result'] === Attempt::VOID);

        $rows = [];
        foreach ($snapshot['standings']['ranking'] as $rank) {
            $athlete = $athletes->get((int) $rank['key']);
            if ($athlete === null || $athlete['withdrawn']) {
                continue;
            }

            $mine = $attempts->where('athlete', $athlete['id']);
            $series = $vertical
                ? $mine->groupBy('height')->sortKeys()->map(fn ($tries, $height) => [
                    'label' => Marks::format((int) $height, 'height'),
                    'value' => $tries->sortBy('attempt_no')->pluck('result')->implode(''),
                ])->values()->all()
                : $mine->sortBy('round')->map(fn (array $a) => [
                    'label' => 'R'.$a['round'],
                    'value' => $a['result'] === Attempt::MARK ? self::metres($a['mark']) : $a['result'],
                ])->values()->all();

            $rows[] = [
                'key' => $athlete['id'],
                'place' => $rank['place'],
                'lane' => null,
                'order' => $athlete['position'],
                'bib' => $athlete['bib'],
                'name' => $athlete['name'],
                'school' => $athlete['school'],
                'colour' => $schools[$athlete['id']] ?? null,
                'mark' => self::metres($rank['best']),
                'status' => $rank['status'],
                'series' => $series,
            ];
        }

        if ($attempts->isEmpty()) {
            usort($rows, fn (array $a, array $b) => $a['order'] <=> $b['order']);
        }

        $current = $vertical ? null : ($snapshot['standings']['order']['current'] ?? null);
        $up = $current !== null ? collect($rows)->firstWhere('key', (int) $current['key']) : null;

        return [
            'unit' => $this->header($unit, 'field'),
            'start' => null,
            'wind' => null,
            'wind_assisted' => false,
            'has_results' => $attempts->isNotEmpty(),
            'rows' => $rows,
            'current' => self::stage($unit->status) === 'live' && $up !== null ? ['key' => $up['key'], 'name' => $up['name'], 'school' => $up['school'], 'bib' => $up['bib'], 'round' => (int) $current['round']] : null,
            'round' => $vertical ? null : ($attempts->max('round') ?: null),
        ];
    }

    /**
     * Start position id => school colour.
     *
     * @return array<int, string|null>
     */
    private function schools(Unit $unit): array
    {
        return $unit->startPositions()->with('entry.school')->get()
            ->mapWithKeys(fn ($position) => [$position->id => $position->entry->school->primary_colour])
            ->all();
    }

    /**
     * Hand times show tenths: 12400 → "12.4", 125100 → "2:05.1".
     */
    public static function tenths(?int $ms): ?string
    {
        if ($ms === null) {
            return null;
        }

        $tenths = intdiv($ms, 100);
        $seconds = intdiv($tenths, 10);
        $tail = '.'.($tenths % 10);

        return $seconds < 60
            ? $seconds.$tail
            : intdiv($seconds, 60).':'.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT).$tail;
    }

    public static function metres(?int $mm): ?string
    {
        return $mm === null ? null : number_format($mm / 1000, 2, '.', '');
    }
}
