<?php

namespace Tests\Unit;

use App\Models\Entry;
use App\Services\Competition\HeatBuilder;
use App\Support\Marks;
use PHPUnit\Framework\TestCase;

class CompetitionMathTest extends TestCase
{
    public function test_marks_parse_and_format(): void
    {
        $this->assertSame(12450, Marks::parse('12.45', 'time'));
        $this->assertSame(125300, Marks::parse('2:05.3', 'time'));
        $this->assertSame(5420, Marks::parse('5.42m', 'distance'));
        $this->assertSame(1650, Marks::parse('1.65', 'height'));
        $this->assertNull(Marks::parse('', 'time'));
        $this->assertNull(Marks::parse('fast', 'time'));

        $this->assertSame('12.45', Marks::format(12450, 'time'));
        $this->assertSame('2:05.30', Marks::format(125300, 'time'));
        $this->assertSame('5.42m', Marks::format(5420, 'distance'));
        $this->assertTrue(Marks::lowerIsBetter('time'));
        $this->assertFalse(Marks::lowerIsBetter('distance'));
    }

    public function test_lane_groups_put_the_fastest_in_the_middle(): void
    {
        $this->assertSame([[3, 4, 5, 6], [7, 8], [1, 2]], HeatBuilder::laneGroups(range(1, 8)));
        $this->assertSame([[2, 3, 4], [5], [1]], HeatBuilder::laneGroups(range(1, 5)));
        $this->assertSame([[1]], HeatBuilder::laneGroups([1]));
    }

    public function test_serpentine_spreads_the_best_across_heats(): void
    {
        $ranked = collect(range(1, 6))->map(fn (int $rank) => tap(new Entry, fn ($entry) => $entry->id = $rank));

        $units = (new HeatBuilder)->serpentine($ranked, 2);

        $this->assertSame([1, 4, 5], array_map(fn ($entry) => $entry->id, $units[0]));
        $this->assertSame([2, 3, 6], array_map(fn ($entry) => $entry->id, $units[1]));
    }
}
