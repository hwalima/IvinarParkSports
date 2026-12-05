<?php

namespace App\Services\Entries;

use App\Models\Athlete;
use App\Models\Entry;
use App\Models\Organisation;
use App\Models\ProgrammeItem;
use Illuminate\Support\Collection;

/**
 * What one import file has already claimed, so rows later in the file are
 * checked against the database plus the earlier rows.
 */
class EntryImportContext
{
    /** @var array<string, true> */
    private array $pairs = [];

    /** @var array<string, int> */
    private array $schoolCounts = [];

    /** @var array<int, int> */
    private array $athleteCounts = [];

    /**
     * @param  Collection<int, ProgrammeItem>  $items
     * @param  array<string, Organisation>  $schools
     * @param  array{per_school_per_item: int, items_per_athlete: int, relay_reserves: int, bib_start: int}  $rules
     */
    public function __construct(
        public readonly Collection $items,
        public readonly array $schools,
        public readonly array $rules,
    ) {}

    public function fileProblem(ProgrammeItem $item, Athlete $athlete): ?string
    {
        $name = $athlete->fullName();

        if (isset($this->pairs["{$item->id}|{$athlete->id}"])) {
            return __(':name is entered twice in this file.', ['name' => $name]);
        }

        $schoolKey = "{$item->id}|{$athlete->organisation_id}";
        $schoolCount = ($this->schoolCounts[$schoolKey] ??= $item->entries()->active()->where('organisation_id', $athlete->organisation_id)->count());

        if ($schoolCount >= $item->entryLimit()) {
            return __(':school already has :limit entries in :item with this file.', [
                'school' => $athlete->school->short_name ?? $athlete->school->name,
                'limit' => $item->entryLimit(),
                'item' => $item->title(),
            ]);
        }

        $athleteCount = ($this->athleteCounts[$athlete->id] ??= Entry::query()->active()
            ->where('athlete_id', $athlete->id)
            ->whereHas('programmeItem', fn ($query) => $query->where('event_id', $item->event_id))
            ->count());

        if ($athleteCount >= $this->rules['items_per_athlete']) {
            return __(':name would be in more than :limit events with this file.', ['name' => $name, 'limit' => $this->rules['items_per_athlete']]);
        }

        return null;
    }

    public function claim(ProgrammeItem $item, Athlete $athlete): void
    {
        $this->pairs["{$item->id}|{$athlete->id}"] = true;
        $this->schoolCounts["{$item->id}|{$athlete->organisation_id}"]++;
        $this->athleteCounts[$athlete->id]++;
    }
}
