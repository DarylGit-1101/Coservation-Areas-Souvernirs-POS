<?php

use App\Models\Device;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, string $id): bool {
    return (string) $user->id === $id;
});

Broadcast::channel('pos.register.{deviceId}', function (User $user, string $deviceId): bool {
    return $user->is_active && Device::query()
        ->where('id', $deviceId)
        ->where('is_active', true)
        ->exists();
});
