<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_code' => ['required', 'string'],
        ]);

        $device = Device::query()
            ->where('code', $data['device_code'])
            ->where('is_active', true)
            ->first();

        if (!$device) {
            return response()->json(['message' => 'Device not found or inactive.'], 422);
        }

        $user = User::query()
            ->where('email', $data['email'])
            ->where('is_active', true)
            ->first();
        
        if (!$user || !Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Invalid credentials.'], 401);
        }

        $device->forceFill(['last_seen_at' => now()])->save();

        $token = $user->createToken($device->code)->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $user,
            'device' => $device,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out.']);
    }
}
