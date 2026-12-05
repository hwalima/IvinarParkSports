<?php

namespace Tests\Unit;

use App\Results\HandTiming;
use App\Results\TrackRanking;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The hand-timing rule and heat places. The cases live in
 * tests/fixtures/timing/*.json so the browser copy
 * (resources/js/lib/judge/timing.ts) gives exactly the same answers.
 */
class TrackTimingTest extends TestCase
{
    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    private static function cases(string $file): array
    {
        /** @var list<array<string, mixed>> $cases */
        $cases = json_decode((string) file_get_contents(__DIR__.'/../fixtures/timing/'.$file), true, flags: JSON_THROW_ON_ERROR);

        $named = [];
        foreach ($cases as $case) {
            $named[(string) $case['name']] = [$case];
        }

        return $named;
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function handCases(): array
    {
        return self::cases('hand.json');
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function trackCases(): array
    {
        return self::cases('track.json');
    }

    /**
     * @param  array<string, mixed>  $case
     */
    #[DataProvider('handCases')]
    public function test_hand_timing_rule(array $case): void
    {
        /** @var list<int|null> $watches */
        $watches = $case['watches'];
        $result = HandTiming::official($watches);

        $this->assertSame($case['expected'], ['time' => $result['time'], 'rule' => $result['rule']]);
    }

    /**
     * @param  array<string, mixed>  $case
     */
    #[DataProvider('trackCases')]
    public function test_heat_places(array $case): void
    {
        /** @var array<string, array{status: string, time: int|null}> $rows */
        $rows = $case['rows'];
        /** @var list<string> $finish */
        $finish = $case['finish'];

        $ranked = array_map(
            fn (array $row) => ['key' => $row['key'], 'place' => $row['place'], 'status' => $row['status']],
            TrackRanking::rank($rows, $finish),
        );

        $this->assertSame($case['expected'], $ranked);
    }

    public function test_reading_up_to_the_tenth(): void
    {
        $this->assertSame(10000, HandTiming::roundUp(10000));
        $this->assertSame(10100, HandTiming::roundUp(10001));
        $this->assertSame(10100, HandTiming::roundUp(10099));
    }
}
