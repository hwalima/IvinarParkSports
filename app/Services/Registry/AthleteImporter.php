<?php

namespace App\Services\Registry;

use App\Enums\Gender;
use App\Enums\OrganisationType;
use App\Models\Athlete;
use App\Models\Organisation;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Throwable;

/**
 * Reads an athlete list from Excel (.xlsx) or CSV, checks every row, and
 * creates the good ones. Two steps so the Meet Director sees problems first:
 *   1. preview(): parse + validate, nothing is saved
 *   2. commit():  create only the rows marked "ok"
 */
class AthleteImporter
{
    public const MAX_ROWS = 2000;

    /**
     * Header aliases → field. Headers are matched case-insensitively with
     * spaces, dashes and slashes ignored.
     */
    private const HEADERS = [
        'firstname' => 'first_name', 'first' => 'first_name', 'name' => 'first_name', 'forename' => 'first_name',
        'lastname' => 'last_name', 'surname' => 'last_name', 'last' => 'last_name',
        'gender' => 'gender', 'sex' => 'gender',
        'dob' => 'dob', 'dateofbirth' => 'dob', 'birthdate' => 'dob', 'birthday' => 'dob',
        'schoolcode' => 'school', 'school' => 'school', 'schoolname' => 'school',
        'idnumber' => 'id_number', 'id' => 'id_number', 'birthcertificate' => 'id_number',
        'birthcertificatenumber' => 'id_number', 'idbirthcertnumber' => 'id_number', 'idbirthcertificatenumber' => 'id_number',
    ];

    /**
     * @return array{rows: list<array<string, mixed>>, counts: array{ok: int, duplicate: int, error: int}, missing_headers: list<string>}
     */
    public function preview(string $path, string $extension, ?int $defaultSchoolId): array
    {
        [$header, $rawRows] = $this->read($path, $extension);

        $columns = [];
        foreach ($header as $index => $title) {
            $key = preg_replace('/[^a-z]/', '', mb_strtolower((string) $title)) ?? '';
            if (isset(self::HEADERS[$key]) && ! in_array(self::HEADERS[$key], $columns, true)) {
                $columns[$index] = self::HEADERS[$key];
            }
        }

        $missing = array_values(array_diff(['first_name', 'last_name', 'gender', 'dob'], $columns));
        if ($defaultSchoolId === null && ! in_array('school', $columns, true)) {
            $missing[] = 'school';
        }

        if ($missing !== []) {
            return ['rows' => [], 'counts' => ['ok' => 0, 'duplicate' => 0, 'error' => 0], 'missing_headers' => $missing];
        }

        $schools = $this->schoolLookup();
        $defaultSchool = $defaultSchoolId ? Organisation::query()->find($defaultSchoolId) : null;
        $seen = [];
        $rows = [];

        foreach ($rawRows as $offset => $cells) {
            $values = [];
            foreach ($columns as $index => $field) {
                $values[$field] = $cells[$index] ?? null;
            }

            if (collect($values)->filter(fn ($value) => filled($value))->isEmpty()) {
                continue; // blank line
            }

            $rows[] = $this->checkRow($offset + 2, $values, $schools, $defaultSchool, $seen);
        }

        $counts = [
            'ok' => count(array_filter($rows, fn (array $row) => $row['status'] === 'ok')),
            'duplicate' => count(array_filter($rows, fn (array $row) => $row['status'] === 'duplicate')),
            'error' => count(array_filter($rows, fn (array $row) => $row['status'] === 'error')),
        ];

        return ['rows' => $rows, 'counts' => $counts, 'missing_headers' => []];
    }

    /**
     * Create every row still marked ok. Re-checks duplicates in case the
     * registry changed since the preview.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{created: int, skipped: int}
     */
    public function commit(array $rows): array
    {
        $created = 0;
        $skipped = 0;

        foreach ($rows as $row) {
            if ($row['status'] !== 'ok') {
                $skipped++;

                continue;
            }

            if (Athlete::findDuplicate($row['first_name'], $row['last_name'], $row['dob'], $row['organisation_id'])) {
                $skipped++;

                continue;
            }

            Athlete::query()->create([
                'first_name' => $row['first_name'],
                'last_name' => $row['last_name'],
                'gender' => $row['gender'],
                'dob' => $row['dob'],
                'organisation_id' => $row['organisation_id'],
                'id_number' => $row['id_number'] ?: null,
            ]);
            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * Write the blank template to a temporary file and return its path.
     */
    public function template(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'arena-athletes').'.xlsx';

        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(
            ['First name', 'Last name', 'Gender', 'Date of birth', 'School code', 'ID / birth cert number'],
            (new Style)->setFontBold(),
        ));
        $writer->addRow(Row::fromValues(['Tariro', 'Ncube', 'Girls', '2011-03-14', 'IPA', '']));
        $writer->addRow(Row::fromValues(['Tawanda', 'Moyo', 'Boys', '2009-11-02', 'IPA', '']));
        $writer->close();

        return $path;
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, Organisation>  $schools
     * @param  array<string, int>  $seen
     * @return array<string, mixed>
     */
    private function checkRow(int $line, array $values, array $schools, ?Organisation $defaultSchool, array &$seen): array
    {
        $errors = [];

        $firstName = Str::of((string) ($values['first_name'] ?? ''))->squish()->title()->toString();
        $lastName = Str::of((string) ($values['last_name'] ?? ''))->squish()->title()->toString();
        $gender = Gender::fromLoose((string) ($values['gender'] ?? ''));
        $dob = $this->parseDate($values['dob'] ?? null);
        $schoolKey = mb_strtolower(trim((string) ($values['school'] ?? '')));
        $school = $schoolKey !== '' ? ($schools[$schoolKey] ?? null) : $defaultSchool;
        $idNumber = trim((string) ($values['id_number'] ?? ''));

        if ($firstName === '' || mb_strlen($firstName) > 100) {
            $errors[] = 'First name is missing.';
        }
        if ($lastName === '' || mb_strlen($lastName) > 100) {
            $errors[] = 'Last name is missing.';
        }
        if (! $gender) {
            $errors[] = 'Gender must be Girls/Boys (or F/M).';
        }
        if (! $dob) {
            $errors[] = 'Date of birth is not a date (use YYYY-MM-DD).';
        } elseif ($dob->isFuture() || $dob->lt(now()->subYears(30))) {
            $errors[] = 'Date of birth looks wrong.';
        }
        if (! $school) {
            $errors[] = $schoolKey !== '' ? "School \"{$values['school']}\" was not found." : 'School is missing.';
        }
        if (mb_strlen($idNumber) > 32) {
            $errors[] = 'ID number is too long.';
        }

        $status = $errors === [] ? 'ok' : 'error';
        $messages = $errors;

        if ($status === 'ok' && $dob !== null) {
            $key = mb_strtolower("{$firstName}|{$lastName}|{$dob->toDateString()}|{$school->id}");

            if (isset($seen[$key])) {
                $status = 'duplicate';
                $messages[] = "Same athlete as line {$seen[$key]}.";
            } elseif ($existing = Athlete::findDuplicate($firstName, $lastName, $dob->toDateString(), $school->id)) {
                $status = 'duplicate';
                $messages[] = "Already registered as {$existing->athlete_number}.";
            }

            $seen[$key] ??= $line;
        }

        return [
            'line' => $line,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'gender' => $gender?->value,
            'gender_label' => $gender?->label(),
            'dob' => $dob?->toDateString(),
            'organisation_id' => $school?->id,
            'school_name' => $school->name ?? (string) ($values['school'] ?? ''),
            'id_number' => $idNumber,
            'status' => $status,
            'messages' => $messages,
        ];
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->startOfDay();
        }

        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        // Excel serial date stored as a number.
        if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
            return Carbon::create(1899, 12, 30)?->addDays((int) $value);
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'Y/m/d'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $value);
            } catch (Throwable) {
                continue;
            }

            if ($date !== null && $date->format($format) === $value) {
                return $date;
            }
        }

        return null;
    }

    /**
     * Schools keyed by lower-case code and lower-case name.
     *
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

    /**
     * @return array{0: list<mixed>, 1: list<list<mixed>>}
     */
    private function read(string $path, string $extension): array
    {
        $reader = $extension === 'csv' ? new CsvReader : new XlsxReader;
        $reader->open($path);

        $header = [];
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $cells = $row->toArray();

                if ($header === []) {
                    $header = $cells;

                    continue;
                }

                $rows[] = $cells;

                if (count($rows) > self::MAX_ROWS) {
                    break;
                }
            }

            break; // first sheet only
        }

        $reader->close();

        return [$header, $rows];
    }
}
