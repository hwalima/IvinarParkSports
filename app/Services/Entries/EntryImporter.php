<?php

namespace App\Services\Entries;

use App\Enums\EntryStatus;
use App\Enums\OrganisationType;
use App\Models\AgeGroup;
use App\Models\Athlete;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Organisation;
use App\Models\ProgrammeItem;
use App\Services\Concerns\ReadsSpreadsheets;
use App\Support\Marks;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * Entries from Excel/CSV (blueprint 05 §3): one row per athlete per event.
 * Same two steps as the athlete import: preview() checks every row against
 * the entry rules, commit() creates the rows still marked ok.
 */
class EntryImporter
{
    use ReadsSpreadsheets;

    public const MAX_ROWS = 3000;

    private const HEADERS = [
        'athletenumber' => 'athlete_number', 'athleteno' => 'athlete_number', 'athleteid' => 'athlete_number', 'number' => 'athlete_number',
        'firstname' => 'first_name', 'first' => 'first_name', 'forename' => 'first_name',
        'lastname' => 'last_name', 'surname' => 'last_name', 'last' => 'last_name',
        'dob' => 'dob', 'dateofbirth' => 'dob', 'birthdate' => 'dob',
        'schoolcode' => 'school', 'school' => 'school', 'schoolname' => 'school',
        'event' => 'event', 'discipline' => 'event', 'eventcode' => 'event', 'disciplinecode' => 'event',
        'agegroup' => 'age_group', 'category' => 'age_group', 'age' => 'age_group',
        'seedmark' => 'seed_mark', 'seed' => 'seed_mark', 'pb' => 'seed_mark', 'bestmark' => 'seed_mark', 'entrymark' => 'seed_mark',
    ];

    public function __construct(private readonly EntryRules $rules) {}

    /**
     * @return array{rows: list<array<string, mixed>>, counts: array{ok: int, error: int}, missing_headers: list<string>}
     */
    public function preview(string $path, string $extension, Event $event, ?int $schoolScope): array
    {
        [$header, $rawRows] = $this->read($path, $extension, self::MAX_ROWS);
        $columns = $this->mapColumns($header, self::HEADERS);

        $missing = in_array('event', $columns, true) ? [] : ['event'];
        $byNumber = in_array('athlete_number', $columns, true);
        $byName = ! array_diff(['first_name', 'last_name', 'dob'], $columns);

        if (! $byNumber && ! $byName) {
            $missing[] = 'athlete_number (or first_name, last_name, dob)';
        }

        if ($missing !== []) {
            return ['rows' => [], 'counts' => ['ok' => 0, 'error' => 0], 'missing_headers' => $missing];
        }

        $context = new EntryImportContext(
            items: $event->programmeItems()->with('discipline', 'ageGroup', 'event')->get(),
            schools: $this->schoolLookup(),
            rules: $event->entryRules(),
        );

        $rows = [];

        foreach ($rawRows as $offset => $cells) {
            $values = [];
            foreach ($columns as $index => $field) {
                $values[$field] = $cells[$index] ?? null;
            }

            if (collect($values)->filter(fn ($value) => filled($value))->isEmpty()) {
                continue;
            }

            $rows[] = $this->checkRow($offset + 2, $values, $context, $schoolScope);
        }

        return [
            'rows' => $rows,
            'counts' => [
                'ok' => count(array_filter($rows, fn (array $row) => $row['status'] === 'ok')),
                'error' => count(array_filter($rows, fn (array $row) => $row['status'] === 'error')),
            ],
            'missing_headers' => [],
        ];
    }

    /**
     * Create the ok rows, re-checking each against the rules as they stand
     * now (entries may have changed since the preview).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{created: int, skipped: int}
     */
    public function commit(Event $event, array $rows, int $userId, bool $late): array
    {
        $created = 0;
        $skipped = 0;

        DB::transaction(function () use ($event, $rows, $userId, $late, &$created, &$skipped) {
            $items = $event->programmeItems()->with('discipline', 'ageGroup', 'event')->get()->keyBy('id');

            foreach ($rows as $row) {
                $item = $items->get($row['programme_item_id'] ?? 0);
                $athlete = $row['status'] === 'ok' ? Athlete::query()->with('school')->find((int) $row['athlete_id']) : null;

                if (! $item || ! $athlete || $this->rules->problem($item, $athlete) !== null) {
                    $skipped++;

                    continue;
                }

                $item->entries()->create([
                    'athlete_id' => $athlete->id,
                    'organisation_id' => $athlete->organisation_id,
                    'seed_mark' => $row['seed_mark'] ?: null,
                    'seed_value' => $row['seed_value'],
                    'status' => EntryStatus::Entered,
                    'is_late' => $late,
                    'created_by' => $userId,
                ]);
                $created++;
            }
        });

        return ['created' => $created, 'skipped' => $skipped];
    }

    public function template(Event $event): string
    {
        $path = tempnam(sys_get_temp_dir(), 'arena-entries').'.xlsx';
        $bold = (new Style)->setFontBold();

        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(
            ['Athlete number', 'First name', 'Last name', 'Date of birth', 'School code', 'Event', 'Age group', 'Seed mark'],
            $bold,
        ));
        $writer->addRow(Row::fromValues(['A00012', '', '', '', '', '100', '', '12.45']));
        $writer->addRow(Row::fromValues(['', 'Tariro', 'Ncube', '2011-03-14', 'IPA', 'LJ', 'U17', '5.42']));

        // A second sheet listing what can be entered, for reference.
        $writer->addNewSheetAndMakeItCurrent()->setName('Programme');
        $writer->addRow(Row::fromValues(['Event code', 'Event', 'Age group', 'Gender'], $bold));
        foreach ($event->programmeItems()->with('discipline', 'ageGroup')->get() as $item) {
            $writer->addRow(Row::fromValues([
                $item->discipline->code, $item->discipline->name, $item->ageGroup->code, $item->ageGroup->gender->label(),
            ]));
        }

        $writer->close();

        return $path;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function checkRow(int $line, array $values, EntryImportContext $context, ?int $schoolScope): array
    {
        $errors = [];
        $eventText = trim((string) ($values['event'] ?? ''));
        $groupText = trim((string) ($values['age_group'] ?? ''));
        $markText = trim((string) ($values['seed_mark'] ?? ''));

        $athlete = $this->findAthlete($values, $context, $errors);

        if ($athlete && $schoolScope !== null && $athlete->organisation_id !== $schoolScope) {
            $errors[] = __(':name is not from your school.', ['name' => $athlete->fullName()]);
        }

        $item = null;
        if ($eventText === '') {
            $errors[] = __('Event is missing.');
        } elseif ($athlete) {
            $item = $this->findItem($context->items, $eventText, $groupText, $athlete, $errors);
        }

        $seedValue = null;
        if ($item && $markText !== '') {
            $unit = $item->discipline->type->unit();
            $seedValue = Marks::parse($markText, $unit);

            if ($seedValue === null) {
                $errors[] = $unit === 'time'
                    ? __('Seed mark ":mark" is not a time (use 12.45 or 2:05.30).', ['mark' => $markText])
                    : __('Seed mark ":mark" is not a distance (use metres, like 5.42).', ['mark' => $markText]);
            }
        }

        if ($errors === [] && $item) {
            $problem = $this->rules->problem($item, $athlete, checkAthleteLimit: true) ?? $context->fileProblem($item, $athlete);

            if ($problem !== null) {
                $errors[] = $problem;
            } else {
                $context->claim($item, $athlete);
            }
        }

        return [
            'line' => $line,
            'athlete_id' => $athlete?->id,
            'athlete_number' => $athlete->athlete_number ?? trim((string) ($values['athlete_number'] ?? '')),
            'name' => $athlete?->fullName() ?? trim(((string) ($values['first_name'] ?? '')).' '.((string) ($values['last_name'] ?? ''))),
            'school' => $athlete ? ($athlete->school->short_name ?? $athlete->school->name) : trim((string) ($values['school'] ?? '')),
            'programme_item_id' => $item?->id,
            'item' => $item?->title() ?? $eventText,
            'seed_mark' => $seedValue !== null ? $markText : '',
            'seed_value' => $seedValue,
            'status' => $errors === [] ? 'ok' : 'error',
            'messages' => $errors,
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  list<string>  $errors
     */
    private function findAthlete(array $values, EntryImportContext $context, array &$errors): ?Athlete
    {
        $number = mb_strtoupper(trim((string) ($values['athlete_number'] ?? '')));

        if ($number !== '') {
            $athlete = Athlete::query()->with('school')->where('athlete_number', $number)->first();

            if (! $athlete) {
                $errors[] = $this->message('No athlete has number :number.', ['number' => $number]);
            }

            return $athlete;
        }

        $first = trim((string) ($values['first_name'] ?? ''));
        $last = trim((string) ($values['last_name'] ?? ''));
        $dob = $this->parseDate($values['dob'] ?? null);
        $schoolKey = mb_strtolower(trim((string) ($values['school'] ?? '')));

        if ($first === '' || $last === '' || ! $dob) {
            $errors[] = $this->message('Give an athlete number, or first name, last name and date of birth.');

            return null;
        }

        $query = Athlete::query()->with('school')
            ->whereRaw('lower(first_name) = ?', [mb_strtolower($first)])
            ->whereRaw('lower(last_name) = ?', [mb_strtolower($last)])
            ->whereDate('dob', $dob->toDateString());

        if ($schoolKey !== '') {
            $school = $context->schools[$schoolKey] ?? null;

            if (! $school) {
                $errors[] = $this->message('School ":school" was not found.', ['school' => $values['school']]);

                return null;
            }

            $query->where('organisation_id', $school->id);
        }

        $matches = $query->limit(2)->get();

        if ($matches->count() > 1) {
            $errors[] = $this->message('More than one :name is registered. Add the school code or athlete number.', ['name' => "{$first} {$last}"]);

            return null;
        }

        if ($matches->isEmpty()) {
            $errors[] = $this->message(':name is not in the athlete registry. Register them first.', ['name' => "{$first} {$last}"]);

            return null;
        }

        return $matches->first();
    }

    /**
     * @param  Collection<int, ProgrammeItem>  $items
     * @param  list<string>  $errors
     */
    private function findItem(Collection $items, string $eventText, string $groupText, Athlete $athlete, array &$errors): ?ProgrammeItem
    {
        $eventKey = mb_strtolower($eventText);
        $groupKey = mb_strtolower($groupText);

        $candidates = $items->filter(fn (ProgrammeItem $item) => (mb_strtolower($item->discipline->code) === $eventKey
                || mb_strtolower($item->discipline->name) === $eventKey)
            && $item->ageGroup->gender === $athlete->gender);

        if ($candidates->isEmpty()) {
            $errors[] = $this->message('":event" is not on the programme for :gender.', ['event' => $eventText, 'gender' => $athlete->gender->label()]);

            return null;
        }

        if ($groupKey !== '') {
            $item = $candidates->first(fn (ProgrammeItem $item) => mb_strtolower($item->ageGroup->code) === $groupKey
                || mb_strtolower($item->ageGroup->label()) === $groupKey);

            if (! $item) {
                $errors[] = $this->message('":event" has no :group race.', ['event' => $eventText, 'group' => $groupText]);
            }

            return $item;
        }

        // No age group given: use the one the athlete's birth date falls in,
        // the narrowest first (U15 before Open).
        $item = $candidates
            ->filter(fn (ProgrammeItem $item) => $athlete->dob->between($item->ageGroup->dob_from, $item->ageGroup->dob_to))
            ->sortBy(fn (ProgrammeItem $item) => $this->span($item->ageGroup))
            ->first();

        if (! $item) {
            $errors[] = $this->message(':name (born :dob) fits no age group for ":event".', [
                'name' => $athlete->fullName(), 'dob' => $athlete->dob->format('j M Y'), 'event' => $eventText,
            ]);
        }

        return $item;
    }

    /**
     * @param  array<string, mixed>  $replace
     */
    private function message(string $key, array $replace = []): string
    {
        return __($key, $replace);
    }

    private function span(AgeGroup $group): int
    {
        return (int) $group->dob_from->diffInDays($group->dob_to, true);
    }

    /**
     * @return array<string, Organisation>
     */
    private function schoolLookup(): array
    {
        $lookup = [];

        foreach (Organisation::query()->where('type', OrganisationType::School)->get(['id', 'name', 'code']) as $school) {
            $lookup[mb_strtolower($school->name)] = $school;

            if ($school->code) {
                $lookup[mb_strtolower($school->code)] = $school;
            }
        }

        return $lookup;
    }
}
