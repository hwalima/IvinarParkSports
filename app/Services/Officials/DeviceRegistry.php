<?php

namespace App\Services\Officials;

use App\Enums\DeviceType;
use App\Models\Device;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Registers and revokes officials' devices (blueprint 05 §11). A pad sends
 * the uuid it keeps in local storage; the first time, a device row is made
 * for it. The session remembers the device, so a revoked phone is signed
 * out even if its storage is cleared (see EnsureDeviceIsActive).
 */
final class DeviceRegistry
{
    public function register(Request $request, User $user, string $uuid, ?DeviceType $type = null): Device
    {
        $uuid = strtolower($uuid);

        /** @var Device $device */
        $device = Device::query()->firstOrNew(['uuid' => $uuid]);

        if (! $device->exists) {
            $device->name = Device::nameFrom($request->userAgent());
        }

        if (! $device->isRevoked()) {
            $device->fill([
                'user_id' => $user->id,
                'type' => $type ?? $device->type,
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
                'ip' => $request->ip(),
                'last_seen_at' => now(),
            ]);
            $device->save();

            if ($request->hasSession()) {
                $request->session()->put(Device::SESSION, $device->id);
            }
        } elseif ($request->hasSession()) {
            // Remember it, so the middleware signs this session out too.
            $request->session()->put(Device::SESSION, $device->id);
        }

        return $device;
    }

    /**
     * The device behind a pad's outbox. Registers it if this is its first
     * write (an outbox filled before devices existed).
     */
    public function forSync(Request $request, User $user, ?string $uuid): ?Device
    {
        if ($uuid === null || ! Str::isUuid($uuid)) {
            return null;
        }

        return $this->register($request, $user, $uuid);
    }

    /**
     * The device this browser session registered, if any.
     */
    public function current(Request $request): ?Device
    {
        $id = $request->hasSession() ? $request->session()->get(Device::SESSION) : null;

        return is_numeric($id) ? Device::query()->find((int) $id) : null;
    }

    public function revoke(Device $device, User $by, ?string $reason = null): void
    {
        $device->forceFill([
            'revoked_at' => now(),
            'revoked_by' => $by->id,
            'revoked_reason' => $reason !== null && trim($reason) !== '' ? Str::limit(trim($reason), 160, '') : null,
        ])->save();

        // "Remember me" would sign the lost phone straight back in.
        $device->user?->forceFill(['remember_token' => Str::random(60)])->save();

        activity('devices')->performedOn($device)->causedBy($by)->event('revoked')
            ->withProperties(array_filter(['device' => $device->name, 'user' => $device->user?->name, 'reason' => $device->revoked_reason]))
            ->log('Device revoked');
    }

    public function restore(Device $device, User $by): void
    {
        $device->forceFill(['revoked_at' => null, 'revoked_by' => null, 'revoked_reason' => null])->save();

        activity('devices')->performedOn($device)->causedBy($by)->event('restored')
            ->withProperties(['device' => $device->name])
            ->log('Device restored');
    }
}
