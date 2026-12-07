<?php

namespace App\Http\Controllers\Live;

use App\Http\Controllers\Controller;
use App\Live\LiveFeed;
use App\Models\Display;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A display device's page (blueprint 07 §1). The token in the address is
 * the screen's only key: no sign-in, so a TV or the LED player can open it.
 */
class ScreenController extends Controller
{
    public function show(Request $request, string $token, LiveFeed $feed): Response
    {
        $display = $this->display($token, $request->boolean('preview'));

        return Inertia::render('screen/Show', [
            'token' => $token,
            'preview' => $request->boolean('preview'),
            'state' => $feed->screen($display),
            'reverb' => LiveFeed::reverb(),
        ]);
    }

    /**
     * Polled by the screen, or fetched when a live ping arrives. With
     * ?stamp= it answers {unchanged: true} when nothing it shows has moved.
     */
    public function state(Request $request, string $token, LiveFeed $feed): JsonResponse
    {
        $display = $this->display($token, $request->boolean('preview'));
        $event = $display->event ?? LiveFeed::currentEvent();
        $stamp = LiveFeed::screenStamp($display, $event);

        $body = $request->query('stamp') === $stamp
            ? ['unchanged' => true, 'now' => (int) floor(microtime(true) * 1000)]
            : $feed->screen($display);

        return response()->json($body)->header('Cache-Control', 'no-store');
    }

    private function display(string $token, bool $preview = false): Display
    {
        $display = Display::query()->where('token', $token)->firstOrFail();

        // Seen-at for the console, written at most every half minute. The
        // console's own previews do not count.
        if (! $preview && ($display->last_seen_at === null || $display->last_seen_at->lt(now()->subSeconds(30)))) {
            Display::query()->whereKey($display->id)->update(['last_seen_at' => now()]);
        }

        return $display;
    }
}
