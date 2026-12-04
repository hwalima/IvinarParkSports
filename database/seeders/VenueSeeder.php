<?php

namespace Database\Seeders;

use App\Enums\VenueAreaType;
use App\Models\Venue;
use Illuminate\Database\Seeder;

/**
 * The host venue and its competition areas (blueprint §7.1). Idempotent.
 */
class VenueSeeder extends Seeder
{
    public function run(): void
    {
        $venue = Venue::query()->firstOrCreate(
            ['name' => config('arena.venue.name')],
            [
                'short_name' => config('arena.venue.short_name'),
                'lane_count' => 8,
                'timezone' => config('arena.venue.timezone'),
            ],
        );

        $areas = [
            [VenueAreaType::Track, 'Main track'],
            [VenueAreaType::LongTripleJump, 'Jumps runway A'],
            [VenueAreaType::LongTripleJump, 'Jumps runway B'],
            [VenueAreaType::HighJump, 'High jump fan'],
            [VenueAreaType::ShotPut, 'Shot put circle'],
            [VenueAreaType::DiscusHammer, 'Discus cage'],
            [VenueAreaType::Javelin, 'Javelin runway'],
            [VenueAreaType::CallRoom, 'Call room'],
            [VenueAreaType::Gate, 'Main gate'],
        ];

        foreach ($areas as $sort => [$type, $name]) {
            $venue->areas()->firstOrCreate(['name' => $name], ['type' => $type, 'sort' => $sort]);
        }
    }
}
