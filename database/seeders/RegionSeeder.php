<?php

namespace Database\Seeders;

use App\Enums\OrganisationType;
use App\Models\Organisation;
use Illuminate\Database\Seeder;

/**
 * The host's own place in the NASH hierarchy. Other provinces, districts and
 * schools are added through the app or by import. Idempotent.
 */
class RegionSeeder extends Seeder
{
    public function run(): void
    {
        $province = Organisation::query()->firstOrCreate(
            ['type' => OrganisationType::Province, 'name' => 'Matabeleland South'],
        );

        $district = Organisation::query()->firstOrCreate(
            ['type' => OrganisationType::District, 'name' => 'Insiza'],
            ['parent_id' => $province->id],
        );

        Organisation::query()->firstOrCreate(
            ['type' => OrganisationType::School, 'name' => 'Ivinar Park Academy'],
            [
                'short_name' => 'IPA',
                'code' => 'IPA',
                'parent_id' => $district->id,
                'primary_colour' => '#fcb913',
                'secondary_colour' => '#0a0a0a',
            ],
        );
    }
}
