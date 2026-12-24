<?php

namespace App\Models\Concerns;

use App\Models\Client;
use App\Models\User;
use App\Services\Access\ClientAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * For every model that belongs to a practice (it has a client_id column).
 *
 * Adds a global scope so queries only return rows from practices the
 * signed-in user may see. Admins see all practices. During a web request
 * with no signed-in user nothing is returned. Console commands and queued
 * jobs are not filtered: they must choose their records explicitly.
 *
 * @mixin Model
 */
trait BelongsToClient
{
    public static function bootBelongsToClient(): void
    {
        static::addGlobalScope('client_access', function (Builder $builder): void {
            $user = Auth::user();

            if (! $user instanceof User) {
                if (app()->bound('request') && request()->route() !== null) {
                    $builder->whereRaw('1 = 0');
                }

                return;
            }

            if ($user->isAdmin()) {
                return;
            }

            $builder->whereIn(
                $builder->qualifyColumn('client_id'),
                app(ClientAccess::class)->assignedClientIds($user),
            );
        });
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
