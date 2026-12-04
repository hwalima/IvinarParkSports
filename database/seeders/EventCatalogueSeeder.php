<?php

namespace Database\Seeders;

use App\Enums\EventType;
use App\Enums\VenueAreaType;
use App\Models\EventDefinition;
use Illuminate\Database\Seeder;

/**
 * Standard athletics events (blueprint §7.1). Idempotent: existing codes are
 * left as the Meet Director edited them.
 */
class EventCatalogueSeeder extends Seeder
{
    public function run(): void
    {
        $track = VenueAreaType::Track;

        // code, name, type, area, wind, relay legs
        $events = [
            ['100m', '100 metres', EventType::Track, $track, true, null],
            ['200m', '200 metres', EventType::Track, $track, true, null],
            ['400m', '400 metres', EventType::Track, $track, false, null],
            ['800m', '800 metres', EventType::Track, $track, false, null],
            ['1500m', '1500 metres', EventType::Track, $track, false, null],
            ['3000m', '3000 metres', EventType::Track, $track, false, null],
            ['5000m', '5000 metres', EventType::Track, $track, false, null],
            ['80mH', '80 metres hurdles', EventType::Track, $track, true, null],
            ['100mH', '100 metres hurdles', EventType::Track, $track, true, null],
            ['110mH', '110 metres hurdles', EventType::Track, $track, true, null],
            ['300mH', '300 metres hurdles', EventType::Track, $track, false, null],
            ['400mH', '400 metres hurdles', EventType::Track, $track, false, null],
            ['2000mSC', '2000 metres steeplechase', EventType::Track, $track, false, null],
            ['3000mSC', '3000 metres steeplechase', EventType::Track, $track, false, null],
            ['4x100m', '4 × 100 metres relay', EventType::Relay, $track, false, 4],
            ['4x400m', '4 × 400 metres relay', EventType::Relay, $track, false, 4],
            ['LJ', 'Long jump', EventType::HorizontalJump, VenueAreaType::LongTripleJump, true, null],
            ['TJ', 'Triple jump', EventType::HorizontalJump, VenueAreaType::LongTripleJump, true, null],
            ['HJ', 'High jump', EventType::VerticalJump, VenueAreaType::HighJump, false, null],
            ['PV', 'Pole vault', EventType::VerticalJump, VenueAreaType::PoleVault, false, null],
            ['SP', 'Shot put', EventType::Throw, VenueAreaType::ShotPut, false, null],
            ['DT', 'Discus throw', EventType::Throw, VenueAreaType::DiscusHammer, false, null],
            ['HT', 'Hammer throw', EventType::Throw, VenueAreaType::DiscusHammer, false, null],
            ['JT', 'Javelin throw', EventType::Throw, VenueAreaType::Javelin, false, null],
        ];

        foreach ($events as $sort => [$code, $name, $type, $area, $wind, $legs]) {
            EventDefinition::query()->firstOrCreate(['code' => $code], [
                'name' => $name,
                'type' => $type,
                'area_type' => $area,
                'wind_required' => $wind,
                'relay_legs' => $legs,
                'sort' => ($sort + 1) * 10,
            ]);
        }
    }
}
