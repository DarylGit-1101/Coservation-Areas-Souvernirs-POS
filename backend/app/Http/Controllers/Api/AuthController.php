<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'staff_id' => ['required', 'string', 'max:32'],
            'password' => ['required', 'string'],
            'device_code' => ['nullable', 'string', 'max:16'],
        ]);

        $device = null;
        $rawDeviceCode = isset($data['device_code']) ? trim($data['device_code']) : '';
        if ($rawDeviceCode !== '') {
            $device = Device::query()
                ->where('code', strtoupper($rawDeviceCode))
                ->where('is_active', true)
                ->first();

            if (! $device) {
                return response()->json(['message' => 'Device not found or inactive.'], 422);
            }
        }

        $staffId = strtoupper(trim($data['staff_id']));

        $user = User::query()
            ->where('staff_id', $staffId)
            ->where('is_active', true)
            ->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Invalid Staff ID or password.'], 401);
        }

        if ($device) {
            $device->forceFill(['last_seen_at' => now()])->save();
        }

        $tokenName = $device ? $device->code : 'pos-client';
        $token = $user->createToken($tokenName)->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $user,
            'device' => $device,
        ]);
    }

    public function pinSwitch(Request $request): JsonResponse
    {
        $data = $request->validate([
            'pin' => ['required', 'digits_between:4,6'],
            'device_code' => ['required', 'string'],
        ]);

        $deviceCode = strtoupper(trim($data['device_code']));

        $device = Device::query()
            ->where('code', $deviceCode)
            ->where('is_active', true)
            ->first();

        if (! $device) {
            return response()->json(['message' => 'Device not found or inactive.'], 422);
        }

        $targetUser = $this->findActiveUserByPin($data['pin']);

        if (! $targetUser) {
            return response()->json(['message' => 'Invalid PIN.'], 401);
        }

        $previousUser = $request->user();
        $previousUser->currentAccessToken()?->delete();

        $device->forceFill(['last_seen_at' => now()])->save();
        $token = $targetUser->createToken($device->code)->plainTextToken;

        AuditLog::query()->create([
            'id' => (string) Str::uuid(),
            'event_type' => 'pin_switch',
            'actor_user_id' => $previousUser->id,
            'approver_user_id' => $targetUser->id,
            'device_id' => $device->id,
            'auditable_type' => User::class,
            'auditable_id' => (string) $targetUser->id,
            'payload' => [
                'from_user_id' => $previousUser->id,
                'to_user_id' => $targetUser->id,
                'device_code' => $device->code,
            ],
            'occurred_at' => now(),
        ]);

        return response()->json([
            'token' => $token,
            'user' => $targetUser,
            'device' => $device,
        ]);
    }

    public function verifyPin(Request $request): JsonResponse
    {
        $data = $request->validate([
            'pin' => ['required', 'digits_between:4,6'],
            'action' => ['required', 'string', 'max:100'],
            'device_code' => ['nullable', 'string'],
        ]);

        $device = null;
        if (! empty($data['device_code'])) {
            $deviceCode = strtoupper(trim($data['device_code']));
            $device = Device::query()
                ->where('code', $deviceCode)
                ->where('is_active', true)
                ->first();
        }

        $actor = $request->user();
        $approver = $this->findActiveUserByPin($data['pin']);

        if (! $approver) {
            AuditLog::query()->create([
                'id' => (string) Str::uuid(),
                'event_type' => 'pin_override_failed',
                'actor_user_id' => $actor->id,
                'device_id' => $device?->id,
                'payload' => [
                    'action' => $data['action'],
                    'reason' => 'invalid_pin',
                ],
                'occurred_at' => now(),
            ]);

            return response()->json(['message' => 'Invalid PIN.'], 401);
        }

        if (! ($approver->role?->canOverridePin() ?? false)) {
            AuditLog::query()->create([
                'id' => (string) Str::uuid(),
                'event_type' => 'pin_override_failed',
                'actor_user_id' => $actor->id,
                'approver_user_id' => $approver->id,
                'device_id' => $device?->id,
                'payload' => [
                    'action' => $data['action'],
                    'reason' => 'insufficient_role',
                    'approver_role' => $approver->role?->value,
                ],
                'occurred_at' => now(),
            ]);

            return response()->json(['message' => 'Supervisor or Admin PIN required.'], 403);
        }

        AuditLog::query()->create([
            'id' => (string) Str::uuid(),
            'event_type' => 'pin_override_verified',
            'actor_user_id' => $actor->id,
            'approver_user_id' => $approver->id,
            'device_id' => $device?->id,
            'payload' => [
                'action' => $data['action'],
            ],
            'occurred_at' => now(),
        ]);

        return response()->json([
            'approved' => true,
            'approver' => [
                'id' => $approver->id,
                'name' => $approver->name,
                'role' => $approver->role->value,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    private function findActiveUserByPin(string $pin): ?User
    {
        return User::query()
            ->where('is_active', true)
            ->whereNotNull('pin_hash')
            ->get()
            ->first(fn (User $user): bool => Hash::check($pin, (string) $user->pin_hash));
    }
}
