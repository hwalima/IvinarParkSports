<?php

namespace App\Services\Concerns;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

/**
 * Shared by the Excel/CSV importers: read the first sheet, and make sense of
 * the many ways people type dates.
 */
trait ReadsSpreadsheets
{
    /**
     * @return array{0: list<mixed>, 1: list<list<mixed>>}
     */
    protected function read(string $path, string $extension, int $maxRows): array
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

                if (count($rows) > $maxRows) {
                    break;
                }
            }

            break; // first sheet only
        }

        $reader->close();

        return [$header, $rows];
    }

    /**
     * Header text → field, ignoring case, spaces and punctuation.
     *
     * @param  list<mixed>  $header
     * @param  array<string, string>  $aliases
     * @return array<int, string>
     */
    protected function mapColumns(array $header, array $aliases): array
    {
        $columns = [];

        foreach ($header as $index => $title) {
            $key = preg_replace('/[^a-z]/', '', mb_strtolower((string) $title)) ?? '';

            if (isset($aliases[$key]) && ! in_array($aliases[$key], $columns, true)) {
                $columns[$index] = $aliases[$key];
            }
        }

        return $columns;
    }

    protected function parseDate(mixed $value): ?Carbon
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
}
