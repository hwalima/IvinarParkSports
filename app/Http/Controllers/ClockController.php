<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * The clock-sync probe (blueprint §12.1): the server's time in milliseconds.
 * Pads call it about ten times a minute to measure their offset.
 */
class ClockController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()
            ->json(['now' => (int) floor(microtime(true) * 1000)])
            ->header('Cache-Control', 'no-store');
    }
}
