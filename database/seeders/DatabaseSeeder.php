<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * The first Super Admin comes from SEED_ADMIN_EMAIL / SEED_ADMIN_PASSWORD
     * in .env. There is no public registration: every other account is
     * created by an admin on the Users page.
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            VenueSeeder::class,
            EventCatalogueSeeder::class,
            RegionSeeder::class,
        ]);

        $email = config('arena.seed_admin.email');
        $password = config('arena.seed_admin.password');

        $admin = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => config('arena.seed_admin.name'),
                'password' => $password ?: Str::password(24),
                'email_verified_at' => now(),
            ],
        );

        $admin->assignRole(Role::SuperAdmin->value);
    }
}
