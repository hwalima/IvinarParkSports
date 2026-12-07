<?php

namespace App\Http\Controllers\Officials;

use App\Enums\DeviceType;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\User;
use App\Services\Officials\DeviceRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Officials' devices (blueprint 05 §11): every phone and laptop that has
 * opened a pad, who used it last, and a one-tap revoke for a lost one.
 * Devices register themselves (register()); there is nothing to create.
 */
class DeviceController extends Controller
{
    public function index(): Response
    {
        $counts = $this->resultCounts();

        $devices = Device::query()
            ->with('user:id,name', 'revoker:id,name')
            ->withCount('assignments')
            ->orderByRaw('revoked_at is not null')
            ->orderByDesc('last_seen_at')
            ->get()
            ->map(fn (Device $device) => [
                'id' => $device->id,
                'name' => $device->name,
                'type' => $device->type?->value,
                'type_label' => $device->type?->label(),
                'user' => $device->user ? ['id' => $device->user->id, 'name' => $device->user->name] : null,
                'user_agent' => $device->user_agent,
                'ip' => $device->ip,
                'last_seen_at' => $device->last_seen_at?->toIso8601String(),
                'created_at' => $device->created_at->toIso8601String(),
                'revoked_at' => $device->revoked_at?->toIso8601String(),
                'revoked_by' => $device->revoker?->name,
                'revoked_reason' => $device->revoked_reason,
                'results' => $counts[$device->id] ?? 0,
                'assignments' => (int) $device->getAttribute('assignments_count'),
            ]);

        return Inertia::render('officials/Devices', [
            'devices' => $devices->values(),
            'types' => DeviceType::options(),
        ]);
    }

    /**
     * A pad says which device it is. JSON, called when a pad opens.
     */
    public function register(Request $request, DeviceRegistry $registry): JsonResponse
    {
        $data = $request->validate([
            'uuid' => ['required', 'uuid'],
            'type' => ['nullable', Rule::enum(DeviceType::class)],
        ]);

        /** @var User $user */
        $user = $request->user();
        $device = $registry->register($request, $user, $data['uuid'], isset($data['type']) ? DeviceType::from($data['type']) : null);

        if ($device->isRevoked()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->flash('status', __('This device was revoked. Ask the Meet Director if that is a mistake.'));

            return response()->json(['revoked' => true, 'message' => __('This device was revoked.')], 403);
        }

        return response()->json(['device' => ['id' => $device->id, 'name' => $device->name], 'revoked' => false]);
    }

    public function update(Request $request, Device $device): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $device->forceFill(['name' => trim($data['name'])])->save();
        $this->toast(__('Device renamed.'));

        return back();
    }

    public function revoke(Request $request, Device $device, DeviceRegistry $registry): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:160']]);

        if ($device->isRevoked()) {
            throw ValidationException::withMessages(['status' => __('This device is already revoked.')]);
        }

        /** @var User $user */
        $user = $request->user();
        $registry->revoke($device, $user, $data['reason'] ?? null);
        $this->toast(__(':name is revoked. It is signed out and nothing more is accepted from it.', ['name' => $device->name]));

        return back();
    }

    public function restore(Request $request, Device $device, DeviceRegistry $registry): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $registry->restore($device, $user);
        $this->toast(__(':name can be used again. Its official signs in again on it.', ['name' => $device->name]));

        return back();
    }

    public function destroy(Device $device): RedirectResponse
    {
        $results = $device->resultCount();
        if ($results > 0) {
            throw ValidationException::withMessages(['status' => trans_choice(
                'This device wrote :count result, so it stays on record. Revoke it instead.|This device wrote :count results, so it stays on record. Revoke it instead.',
                $results,
            )]);
        }

        $device->delete();
        $this->toast(__('Device removed. If it opens a pad again it registers as new.'));

        return back();
    }

    /**
     * @return array<int, int> device id => result rows written
     */
    private function resultCounts(): array
    {
        $counts = [];
        foreach (['attempts', 'start_signals', 'hand_times', 'performances'] as $table) {
            $rows = DB::table($table)->whereNotNull('device_id')->select('device_id', DB::raw('count(*) as total'))->groupBy('device_id')->get();
            foreach ($rows as $row) {
                $counts[(int) $row->device_id] = ($counts[(int) $row->device_id] ?? 0) + (int) $row->total;
            }
        }

        return $counts;
    }
}
