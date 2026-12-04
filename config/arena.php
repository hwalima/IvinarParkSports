<?php

/*
 * ARENA — Ivinar Park Sports Arena meet management.
 * Venue- and brand-level settings. Meet-specific settings live in the database.
 */

return [

    'venue' => [
        'name' => env('ARENA_VENUE_NAME', 'Ivinar Park Sports Arena'),
        'short_name' => env('ARENA_VENUE_SHORT_NAME', 'ARENA'),
        'host' => env('ARENA_HOST_ORG', 'Ivinar Park Academy'),
        'timezone' => env('ARENA_TIMEZONE', 'Africa/Harare'),
    ],

    'brand' => [
        'gold' => '#fcb913',
        'white' => '#ffffff',
        'ink' => '#0a0a0a',
    ],

    // First Super Admin, created by `php artisan db:seed`.
    'seed_admin' => [
        'name' => env('SEED_ADMIN_NAME', 'ARENA Admin'),
        'email' => env('SEED_ADMIN_EMAIL', 'admin@arena.test'),
        'password' => env('SEED_ADMIN_PASSWORD'),
    ],

];
