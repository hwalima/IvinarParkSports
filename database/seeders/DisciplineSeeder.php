<?php

namespace Database\Seeders;

use App\Enums\DisciplineType;
use App\Enums\SpaceType;
use App\Models\Discipline;
use Illuminate\Database\Seeder;

/**
 * Standard athletics disciplines (blueprint 05 §1). Idempotent: existing codes are
 * left as the Meet Director edited them.
 */
class DisciplineSeeder extends Seeder
{
    public function run(): void
    {
        $track = SpaceType::Track;

        // code, name, type, area, wind, relay legs
        $disciplines = [
            ['100m', '100 metres', DisciplineType::Track, $track, true, null],
            ['200m', '200 metres', DisciplineType::Track, $track, true, null],
            ['400m', '400 metres', DisciplineType::Track, $track, false, null],
            ['800m', '800 metres', DisciplineType::Track, $track, false, null],
            ['1500m', '1500 metres', DisciplineType::Track, $track, false, null],
            ['3000m', '3000 metres', DisciplineType::Track, $track, false, null],
            ['5000m', '5000 metres', DisciplineType::Track, $track, false, null],
            ['80mH', '80 metres hurdles', DisciplineType::Track, $track, true, null],
            ['100mH', '100 metres hurdles', DisciplineType::Track, $track, true, null],
            ['110mH', '110 metres hurdles', DisciplineType::Track, $track, true, null],
            ['300mH', '300 metres hurdles', DisciplineType::Track, $track, false, null],
            ['400mH', '400 metres hurdles', DisciplineType::Track, $track, false, null],
            ['2000mSC', '2000 metres steeplechase', DisciplineType::Track, $track, false, null],
            ['3000mSC', '3000 metres steeplechase', DisciplineType::Track, $track, false, null],
            ['4x100m', '4 × 100 metres relay', DisciplineType::Relay, $track, false, 4],
            ['4x400m', '4 × 400 metres relay', DisciplineType::Relay, $track, false, 4],
            ['LJ', 'Long jump', DisciplineType::HorizontalJump, SpaceType::LongTripleJump, true, null],
            ['TJ', 'Triple jump', DisciplineType::HorizontalJump, SpaceType::LongTripleJump, true, null],
            ['HJ', 'High jump', DisciplineType::VerticalJump, SpaceType::HighJump, false, null],
            ['PV', 'Pole vault', DisciplineType::VerticalJump, SpaceType::PoleVault, false, null],
            ['SP', 'Shot put', DisciplineType::Throw, SpaceType::ShotPut, false, null],
            ['DT', 'Discus throw', DisciplineType::Throw, SpaceType::DiscusHammer, false, null],
            ['HT', 'Hammer throw', DisciplineType::Throw, SpaceType::DiscusHammer, false, null],
            ['JT', 'Javelin throw', DisciplineType::Throw, SpaceType::Javelin, false, null],
        ];

        foreach ($disciplines as $sort => [$code, $name, $type, $area, $wind, $legs]) {
            Discipline::query()->firstOrCreate(['code' => $code], [
                'name' => $name,
                'type' => $type,
                'space_type' => $area,
                'wind_required' => $wind,
                'relay_legs' => $legs,
                'sort' => ($sort + 1) * 10,
            ]);
        }
    }
}
