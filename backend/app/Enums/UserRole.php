<?php

namespace App\Enums;

enum UserRole: string
{
    case Cashier = 'cashier';
    case Supervisor = 'supervisor';
    case Admin = 'admin';

    public function canAccessAdminPanel(): bool
    {
        return in_array($this, [self::Supervisor, self::Admin], true);
    }

    public function canOverridePin(): bool
    {
        return in_array($this, [self::Supervisor, self::Admin], true);
    }

    public function canManageDevices(): bool
    {
        return in_array($this, [self::Supervisor, self::Admin], true);
    }

    public function canManageShifts(): bool
    {
        return in_array($this, [self::Supervisor, self::Admin], true);
    }
}
