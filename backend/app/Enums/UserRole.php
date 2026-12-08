<?php

namespace App\Enums;

enum UserRole: string
{
    case Cashier = 'cashier';
    case Supervisor = 'supervisor';
    case Admin = 'admin';

    public function isAdmin(): bool
    {
        return $this === self::Admin;
    }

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
        return $this === self::Admin;
    }

    public function canManageCatalog(): bool
    {
        return $this === self::Admin;
    }

    public function canManageShifts(): bool
    {
        return in_array($this, [self::Supervisor, self::Admin], true);
    }
}
