<?php

namespace Tests\Unit;

use App\Enums\Role;
use PHPUnit\Framework\TestCase;
use ValueError;

class RoleTest extends TestCase
{
    public function test_roles_match_the_roles_table(): void
    {
        // These ids are inserted by the users migration.
        $this->assertSame(1, Role::Admin->value);
        $this->assertSame(2, Role::Employee->value);
        $this->assertSame(Role::Admin, Role::fromKey('admin'));
        $this->assertSame(Role::Employee, Role::fromKey('employee'));
        $this->assertSame('Admin', Role::Admin->label());
    }

    public function test_an_unknown_role_is_refused(): void
    {
        $this->expectException(ValueError::class);

        Role::fromKey('superuser');
    }
}
