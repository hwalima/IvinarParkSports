<?php

namespace Tests\Unit;

use App\Results\HorizontalOrder;
use App\Results\HorizontalRanking;
use App\Results\VerticalOrder;
use App\Results\VerticalRanking;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The field ranking rules. The cases live in tests/fixtures/ranking/*.json so
 * the browser copy of the engines (resources/js/lib/judge/ranking.ts) is held
 * to exactly the same answers.
 */
class FieldRankingTest extends TestCase
{
    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function cases(string $file): array
    {
        /** @var list<array<string, mixed>> $cases */
        $cases = json_decode((string) file_get_contents(__DIR__.'/../fixtures/ranking/'.$file), true, flags: JSON_THROW_ON_ERROR);

        $named = [];
        foreach ($cases as $case) {
            $named[(string) $case['name']] = [$case];
        }

        return $named;
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function horizontalCases(): array
    {
        return self::cases('horizontal.json');
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function orderCases(): array
    {
        return self::cases('order.json');
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function verticalCases(): array
    {
        return self::cases('vertical.json');
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function verticalOrderCases(): array
    {
        return self::cases('vertical-order.json');
    }

    /**
     * @param  array<string, mixed>  $case
     */
    #[DataProvider('horizontalCases')]
    public function test_horizontal_ranking(array $case): void
    {
        $rows = HorizontalRanking::rank($case['attempts']);

        $this->assertSame(
            $case['expected'],
            array_map(fn (array $row) => ['key' => $row['key'], 'place' => $row['place'], 'status' => $row['status']], $rows),
        );
    }

    /**
     * @param  array<string, mixed>  $case
     */
    #[DataProvider('orderCases')]
    public function test_horizontal_competition_order(array $case): void
    {
        $plan = HorizontalOrder::plan($case['start'], $case['attempts'], $case['rounds'], $case['cut'], $case['finalists']);

        if ($case['final_order'] !== null) {
            $this->assertSame($case['final_order'], $plan['rounds'][$case['cut'] + 1]);
        }

        $this->assertSame($case['current'], $plan['current']);
        $this->assertSame($case['next'], $plan['next']);
    }

    /**
     * @param  array<string, mixed>  $case
     */
    #[DataProvider('verticalCases')]
    public function test_vertical_count_back(array $case): void
    {
        $rows = VerticalRanking::rank($case['heights'], $case['records'], $case['jump_off']);

        $this->assertSame(
            $case['expected'],
            array_map(fn (array $row) => [
                'key' => $row['key'],
                'place' => $row['place'],
                'status' => $row['status'],
                'best' => $row['best'],
                'out' => $row['out'],
                'jump_off' => $row['jump_off'],
            ], $rows),
        );
    }

    /**
     * @param  array<string, mixed>  $case
     */
    #[DataProvider('verticalOrderCases')]
    public function test_vertical_order(array $case): void
    {
        $plan = VerticalOrder::plan($case['start'], $case['heights'], $case['records']);

        $this->assertSame($case['expected'], array_intersect_key($plan, $case['expected']));
    }

    public function test_bar_raise_suggestion_follows_the_last_step(): void
    {
        $this->assertSame(1200, VerticalOrder::suggestNext([], 1200, 50));
        $this->assertSame(1250, VerticalOrder::suggestNext([1200], 1200, 50));
        $this->assertSame(1320, VerticalOrder::suggestNext([1200, 1250, 1280, 1300], 1200, 50));
    }
}
