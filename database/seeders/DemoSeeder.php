<?php

namespace Database\Seeders;

use App\Enums\OrganisationType;
use App\Models\Athlete;
use App\Models\Organisation;
use Illuminate\Database\Seeder;

/**
 * Sample schools and athletes for trying the screens locally. Never run in
 * production:  php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('DemoSeeder refuses to run in production.');

            return;
        }

        $district = Organisation::query()
            ->where('type', OrganisationType::District)
            ->where('name', 'Insiza')
            ->firstOrFail();

        $schools = Organisation::factory()
            ->count(6)
            ->sequence(fn ($sequence) => ['code' => 'DEMO'.($sequence->index + 1)])
            ->create([
                'parent_id' => $district->id,
            ]);

        $schools->push(Organisation::query()->where('code', 'IPA')->firstOrFail());

        foreach ($schools as $school) {
            Athlete::factory()->count(12)->create(['organisation_id' => $school->id]);
        }
    }
}
