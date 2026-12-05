<?php

namespace App\Support;

/**
 * Turns marks typed by people ("12.45", "2:05.3", "5.42m") into numbers we
 * can sort, and back. Times are stored in milliseconds (lower is better);
 * distances and heights in millimetres (higher is better).
 */
final class Marks
{
    public static function parse(?string $raw, string $unit): ?int
    {
        $raw = trim((string) $raw);

        if ($raw === '') {
            return null;
        }

        return match ($unit) {
            'time' => self::parseTime($raw),
            'distance', 'height' => self::parseLength($raw),
            'points' => ctype_digit($raw) ? (int) $raw : null,
            default => null,
        };
    }

    public static function format(?int $value, string $unit): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($unit === 'points') {
            return (string) $value;
        }

        if ($unit !== 'time') {
            return number_format($value / 1000, 2, '.', '').'m';
        }

        $hundredths = intdiv($value + 5, 10);
        $seconds = intdiv($hundredths, 100);
        $fraction = str_pad((string) ($hundredths % 100), 2, '0', STR_PAD_LEFT);

        if ($seconds < 60) {
            return $seconds.'.'.$fraction;
        }

        $minutes = intdiv($seconds, 60);
        $rest = str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT);

        if ($minutes < 60) {
            return $minutes.':'.$rest.'.'.$fraction;
        }

        return intdiv($minutes, 60).':'.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).':'.$rest.'.'.$fraction;
    }

    /**
     * True when $a is a better mark than $b for this unit.
     */
    public static function lowerIsBetter(string $unit): bool
    {
        return $unit === 'time';
    }

    private static function parseTime(string $raw): ?int
    {
        $raw = str_replace(',', '.', $raw);

        if (! preg_match('/^(?:(\d{1,2}):)?(?:(\d{1,2}):)?(\d{1,2})(?:\.(\d{1,3}))?$/', $raw, $m)) {
            return null;
        }

        // With two colons the first group is hours; with one it is minutes.
        [$hours, $minutes] = $m[2] !== '' ? [(int) $m[1], (int) $m[2]] : [0, (int) $m[1]];
        $seconds = (int) $m[3];

        if (($m[1] !== '' && $seconds > 59) || $minutes > 59) {
            return null;
        }

        $millis = (int) str_pad(substr($m[4] ?? '', 0, 3), 3, '0');
        $total = (($hours * 60 + $minutes) * 60 + $seconds) * 1000 + $millis;

        return $total > 0 ? $total : null;
    }

    private static function parseLength(string $raw): ?int
    {
        $raw = strtolower(str_replace([',', ' '], ['.', ''], $raw));

        if (preg_match('/^(\d{1,3}(?:\.\d{1,3})?)m?$/', $raw, $m)) {
            $mm = (int) round((float) $m[1] * 1000);

            return $mm > 0 ? $mm : null;
        }

        if (preg_match('/^(\d{1,5})cm$/', $raw, $m)) {
            return (int) $m[1] * 10 ?: null;
        }

        return null;
    }
}
