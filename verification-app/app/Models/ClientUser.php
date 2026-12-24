<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * An employee's access to one practice.
 *
 * @property string $client_id
 * @property string $user_id
 * @property bool $can_edit_completed
 * @property string|null $assigned_by
 * @property Carbon|null $assigned_at
 */
class ClientUser extends Pivot
{
    protected $table = 'client_user';

    public $incrementing = false;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'can_edit_completed' => 'boolean',
            'assigned_at' => 'datetime',
        ];
    }
}
