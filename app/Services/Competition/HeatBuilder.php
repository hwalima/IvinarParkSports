<?php

namespace App\Services\Competition;

use App\Enums\DisciplineType;
use App\Enums\RoundType;
use App\Enums\UnitStatus;
use App\Models\Entry;
use App\Models\ProgrammeItem;
use App\Models\Round;
use App\Support\Marks;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Random\Randomizer;

/**
 * Seeds a programme item's entries into heats or flights (blueprint 05 §4):
 *
 *  - rank by seed mark (best first; entries without a mark drawn at random
 *    after them);
 *  - spread the ranks across heats in a serpentine (1-2-3-3-2-1...) so every
 *    heat gets a fair share of the fast athletes;
 *  - draw lanes in groups: the best-ranked into the middle lanes, the next
 *    into the outside lanes, the rest into the inside lanes;
 *  - waterfall starts and field flights get a random order instead.
 */
class HeatBuilder
{
    public const MODE_LANES = 'lanes';

    public const MODE_WATERFALL = 'waterfall';

    public const MODE_FLIGHTS = 'flights';

    private Randomizer $random;

    public function __construct(?Randomizer $random = null)
    {
        $this->random = $random ?? new Randomizer;
    }

    /**
     * The mode a discipline normally uses: field events go in flights,
     * 800 m and longer start in a waterfall, everything else in lanes.
     */
    public static function defaultMode(ProgrammeItem $item): string
    {
        $discipline = $item->discipline;

        if (! in_array($discipline->type, [DisciplineType::Track, DisciplineType::Relay], true)) {
            return self::MODE_FLIGHTS;
        }

        if ($discipline->type === DisciplineType::Track && (int) $discipline->code >= 800) {
            return self::MODE_WATERFALL;
        }

        return self::MODE_LANES;
    }

    /**
     * Replace the item's rounds with a freshly drawn first round.
     *
     * @param  array{mode: string, lanes?: list<int>, max_per_unit?: int|null, qualify_by_place?: int|null, qualify_by_time?: int|null}  $options
     */
    public function build(ProgrammeItem $item, array $options): Round
    {
        $item->loadMissing('discipline');
        $mode = $options['mode'];
        $lanes = $options['lanes'] ?? [];
        $capacity = $mode === self::MODE_LANES ? count($lanes) : max(1, (int) ($options['max_per_unit'] ?? 12));

        $ranked = $this->rank($item->entries()->active()->get(), $item->discipline->type->unit());
        $unitCount = max(1, (int) ceil($ranked->count() / $capacity));
        $units = $this->serpentine($ranked, $unitCount);

        $isField = $mode === self::MODE_FLIGHTS;
        $type = $isField || $unitCount === 1 ? RoundType::Final : RoundType::Heat;

        return DB::transaction(function () use ($item, $options, $mode, $lanes, $units, $type) {
            $item->rounds()->delete();

            /** @var Round $round */
            $round = $item->rounds()->create([
                'type' => $type,
                'sort' => 1,
                'qualify_by_place' => $type === RoundType::Heat ? ($options['qualify_by_place'] ?? null) : null,
                'qualify_by_time' => $type === RoundType::Heat ? ($options['qualify_by_time'] ?? null) : null,
                'settings' => [
                    'mode' => $mode,
                    'lanes' => $mode === self::MODE_LANES ? $lanes : null,
                    'max_per_unit' => $mode === self::MODE_LANES ? null : ($options['max_per_unit'] ?? 12),
                ],
            ]);

            foreach ($units as $index => $entries) {
                $unit = $round->units()->create([
                    'number' => $index + 1,
                    'scheduled_at' => $item->scheduled_at,
                    'status' => UnitStatus::Scheduled,
                ]);

                $placed = $mode === self::MODE_LANES
                    ? $this->drawLanes($entries, $lanes)
                    : $this->drawOrder($entries);

                foreach ($placed as $position => [$entry, $lane]) {
                    $unit->startPositions()->create([
                        'entry_id' => $entry->id,
                        'lane' => $lane,
                        'position' => $position + 1,
                    ]);
                }
            }

            return $round->load('units.startPositions');
        });
    }

    /**
     * Best first. Entries with no seed mark go last, in random order.
     *
     * @param  Collection<int, Entry>  $entries
     * @return Collection<int, Entry>
     */
    public function rank(Collection $entries, string $unit): Collection
    {
        [$marked, $unmarked] = $entries->partition(fn (Entry $entry) => $entry->seed_value !== null);

        $marked = Marks::lowerIsBetter($unit)
            ? $marked->sortBy([['seed_value', 'asc'], ['id', 'asc']])
            : $marked->sortBy([['seed_value', 'desc'], ['id', 'asc']]);

        return $marked->values()->concat($this->random->shuffleArray($unmarked->values()->all()));
    }

    /**
     * @param  Collection<int, Entry>  $ranked
     * @return list<list<Entry>>
     */
    public function serpentine(Collection $ranked, int $unitCount): array
    {
        $units = array_fill(0, $unitCount, []);

        foreach ($ranked->values() as $rank => $entry) {
            $block = intdiv($rank, $unitCount);
            $offset = $rank % $unitCount;
            $units[$block % 2 === 0 ? $offset : $unitCount - 1 - $offset][] = $entry;
        }

        return $units;
    }

    /**
     * Lanes in draw groups: middle, then outside, then inside. For lanes 1–8
     * that is [3,4,5,6], [7,8], [1,2].
     *
     * @param  list<int>  $lanes
     * @return list<list<int>>
     */
    public static function laneGroups(array $lanes): array
    {
        sort($lanes);
        $count = count($lanes);
        $half = intdiv($count + 1, 2);
        $start = intdiv($count - $half, 2);

        return array_values(array_filter([
            array_slice($lanes, $start, $half),
            array_slice($lanes, $start + $half),
            array_slice($lanes, 0, $start),
        ], fn (array $group) => $group !== []));
    }

    /**
     * @param  list<Entry>  $ranked  best first
     * @param  list<int>  $lanes
     * @return list<array{0: Entry, 1: int}> sorted by lane
     */
    public function drawLanes(array $ranked, array $lanes): array
    {
        $placed = [];
        $queue = $ranked;

        foreach (self::laneGroups($lanes) as $group) {
            $drawn = $this->random->shuffleArray($group);

            foreach ($drawn as $lane) {
                $entry = array_shift($queue);

                if ($entry === null) {
                    break 2;
                }

                $placed[] = [$entry, $lane];
            }
        }

        usort($placed, fn (array $a, array $b) => $a[1] <=> $b[1]);

        return $placed;
    }

    /**
     * @param  list<Entry>  $entries
     * @return list<array{0: Entry, 1: null}>
     */
    public function drawOrder(array $entries): array
    {
        return array_map(fn (Entry $entry) => [$entry, null], $this->random->shuffleArray($entries));
    }
}
