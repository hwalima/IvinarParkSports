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

    /*
     * Accreditation tags (blueprint 06 §2). The QR is signed with Ed25519;
     * gate scanners hold only the public key. `key` is the 32-byte seed in
     * base64, made by `php artisan arena:credential-key`. The venue server
     * and the online copy must share it, or tags printed on one fail on the
     * other. After a rotation the previous public key still verifies, so
     * tags already printed keep working until the event ends.
     */
    'credentials' => [
        'key' => env('ARENA_CREDENTIAL_KEY'),
        'key_id' => env('ARENA_CREDENTIAL_KEY_ID', 'v1'),
        'previous_public_key' => env('ARENA_CREDENTIAL_PREVIOUS_PUBLIC_KEY'),
        'previous_key_id' => env('ARENA_CREDENTIAL_PREVIOUS_KEY_ID'),
    ],

    // First Super Admin, created by `php artisan db:seed`.
    'seed_admin' => [
        'name' => env('SEED_ADMIN_NAME', 'ARENA Admin'),
        'email' => env('SEED_ADMIN_EMAIL', 'admin@arena.test'),
        'password' => env('SEED_ADMIN_PASSWORD'),
    ],

];
