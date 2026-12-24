<?php

namespace App\Enums;

/**
 * Matches the rows of the roles table (inserted by the users migration).
 */
enum Role: int
{
    case Admin = 1;
    case Employee = 2;

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Employee => 'Employee',
        };
    }

    public function key(): string
    {
        return match ($this) {
            self::Admin => 'admin',
            self::Employee => 'employee',
        };
    }

    public static function fromKey(string $key): self
    {
        return match ($key) {
            'admin' => self::Admin,
            'employee' => self::Employee,
            default => throw new \ValueError("Unknown role [{$key}]."),
        };
    }
}
