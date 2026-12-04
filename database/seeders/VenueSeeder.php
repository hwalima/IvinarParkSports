<?php

namespace Database\Seeders;

use App\Enums\SpaceType;
use App\Models\Venue;
use Illuminate\Database\Seeder;

/**
 * The host venue and its bookable spaces (blueprint §7.17). Idempotent:
 * spaces the Venue Manager renamed or edited are left alone.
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

        $spaces = [
            [SpaceType::Track, 'Main track', null, true],
            [SpaceType::LongTripleJump, 'Jumps runway A', null, true],
            [SpaceType::LongTripleJump, 'Jumps runway B', null, true],
            [SpaceType::HighJump, 'High jump fan', null, true],
            [SpaceType::ShotPut, 'Shot put circle', null, true],
            [SpaceType::DiscusHammer, 'Discus cage', null, true],
            [SpaceType::Javelin, 'Javelin runway', null, true],
            [SpaceType::CallRoom, 'Call room', null, true],
            [SpaceType::Gate, 'Main gate', null, false],
            [SpaceType::Pitch, 'Main pitch (infield)', null, true],
            [SpaceType::Stand, 'Main stand', null, true],
            [SpaceType::Parking, 'Car park', null, true],
        ];

        foreach ($spaces as $sort => [$type, $name, $capacity, $bookable]) {
            $venue->spaces()->firstOrCreate(['name' => $name], [
                'type' => $type,
                'capacity' => $capacity,
                'is_bookable' => $bookable,
                'sort' => $sort,
            ]);
        }
    }
}
