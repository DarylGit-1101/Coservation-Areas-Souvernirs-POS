<?php

namespace App\Http\Controllers\Api;

use App\Enums\DeviceType;
use App\Enums\ShiftStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\Shift;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DeviceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if (! ($request->user()?->role?->canManageDevices() ?? false)) {
            return response()->json(['message' => 'Admin authorization required to manage terminal devices.'], 403);
        }

        $devices = Device::query()
            ->where('is_active', true)
            ->with([
                'shifts' => fn ($query) => $query
                    ->where('status', ShiftStatus::Open)
                    ->latest('opened_at')
                    ->limit(1),
            ])
            ->orderBy('code')
            ->get();

        return response()->json([
            'devices' => $devices->map(fn (Device $device): array => $this->formatDevice($device, $device->shifts->first()))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! ($user?->role?->canManageDevices() ?? false)) {
            return response()->json(['message' => 'Admin authorization required to manage terminal devices.'], 403);
        }

        $normalizedCode = is_string($request->input('code'))
            ? strtoupper(trim($request->input('code')))
            : $request->input('code');

        $request->merge(['code' => $normalizedCode]);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:16', 'regex:/^[A-Z0-9_-]+$/', 'unique:devices,code'],
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::enum(DeviceType::class)],
            'paired_device_id' => ['nullable', 'uuid', 'exists:devices,id'],
        ]);

        $device = Device::query()->create([
            'code' => $validated['code'],
            'name' => trim($validated['name']),
            'type' => DeviceType::from($validated['type']),
            'paired_device_id' => $validated['paired_device_id'] ?? null,
            'is_active' => true,
            'last_seen_at' => now(),
        ]);

        AuditLog::query()->create([
            'id' => (string) Str::uuid(),
            'event_type' => 'device_created',
            'actor_user_id' => $user->id,
            'device_id' => $device->id,
            'auditable_type' => Device::class,
            'auditable_id' => $device->id,
            'payload' => [
                'code' => $device->code,
                'name' => $device->name,
                'type' => $device->type->value,
                'paired_device_id' => $device->paired_device_id,
            ],
            'occurred_at' => now(),
        ]);

        return response()->json([
            'device' => $this->formatDevice($device, null),
        ], 201);
    }

    public function activeShift(Device $device): JsonResponse
    {
        if (! $device->is_active) {
            return response()->json(['message' => 'Device not found or inactive.'], 404);
        }

        $openShift = $device->shifts()
            ->where('status', ShiftStatus::Open)
            ->latest('opened_at')
            ->first();

        return response()->json([
            'device' => $this->formatDevice($device, $openShift),
            'active_shift' => $openShift ? $this->formatShift($openShift) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDevice(Device $device, ?Shift $openShift): array
    {
        return [
            'id' => $device->id,
            'code' => $device->code,
            'name' => $device->name,
            'type' => $device->type->value,
            'paired_device_id' => $device->paired_device_id,
            'is_active' => (bool) $device->is_active,
            'last_seen_at' => $device->last_seen_at?->toIso8601String(),
            'last_synced_at' => $device->last_synced_at?->toIso8601String(),
            'active_shift' => $openShift ? $this->formatShift($openShift) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatShift(Shift $shift): array
    {
        return [
            'id' => $shift->id,
            'device_id' => $shift->device_id,
            'opened_by_user_id' => $shift->opened_by_user_id,
            'closed_by_user_id' => $shift->closed_by_user_id,
            'status' => $shift->status->value,
            'opening_float_cents' => (int) $shift->opening_float_cents,
            'expected_cash_cents' => $shift->expected_cash_cents !== null ? (int) $shift->expected_cash_cents : null,
            'counted_cash_cents' => $shift->counted_cash_cents !== null ? (int) $shift->counted_cash_cents : null,
            'variance_cents' => $shift->variance_cents !== null ? (int) $shift->variance_cents : null,
            'opened_at' => $shift->opened_at?->toIso8601String(),
            'closed_at' => $shift->closed_at?->toIso8601String(),
            'notes' => $shift->notes,
        ];
    }
}
