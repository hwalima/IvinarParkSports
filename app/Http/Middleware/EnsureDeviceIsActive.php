<?php

namespace App\Http\Middleware;

use App\Models\Device;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out a session whose device was revoked (blueprint 05 §11: a lost
 * phone is cut off at once). The session remembers the device its pad
 * registered, so clearing the phone's storage does not get round it.
 * Also notes when the device was last seen, at most once a minute.
 */
class EnsureDeviceIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->hasSession() ? $request->session()->get(Device::SESSION) : null;

        if (! is_numeric($id) || $request->user() === null) {
            return $next($request);
        }

        $device = Device::query()->find((int) $id);

        if ($device === null) {
            $request->session()->forget(Device::SESSION);

            return $next($request);
        }

        if ($device->isRevoked()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $message = __('This device was revoked. Ask the Meet Director if that is a mistake.');

            if ($request->expectsJson()) {
                return response()->json(['message' => $message, 'revoked' => true], 403);
            }

            return redirect()->route('login')->with('status', $message);
        }

        if ($device->last_seen_at === null || $device->last_seen_at->lt(now()->subMinute())) {
            Device::query()->whereKey($device->id)->update(['last_seen_at' => now(), 'ip' => $request->ip()]);
        }

        return $next($request);
    }
}
