<?php

namespace App\Services\Access;

use App\Models\Client;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * The one place that decides which practices a user may see.
 *
 * Admins see every practice. Employees see only the practices assigned to
 * them in client_user. A practice the user can't see is reported as "not
 * found" (404), so its existence isn't revealed.
 */
final class ClientAccess
{
    /**
     * A subquery of the practice ids assigned to this user, for whereIn().
     */
    public function assignedClientIds(User $user): QueryBuilder
    {
        return DB::table('client_user')->select('client_id')->where('user_id', $user->getKey());
    }

    /**
     * Practices this user may see, as a query (active and inactive).
     *
     * @return Builder<Client>
     */
    public function clients(User $user): Builder
    {
        $query = Client::query();

        if (! $user->isAdmin()) {
            $query->whereIn('id', $this->assignedClientIds($user));
        }

        return $query;
    }

    public function canAccess(User $user, Client|string $client): bool
    {
        $clientId = $client instanceof Client ? $client->getKey() : $client;

        return $this->clients($user)->whereKey($clientId)->exists();
    }

    /**
     * @throws ModelNotFoundException<Client>
     */
    public function findOrFail(User $user, string $clientId): Client
    {
        $client = $this->clients($user)->whereKey($clientId)->first();

        if ($client === null) {
            throw (new ModelNotFoundException)->setModel(Client::class, [$clientId]);
        }

        return $client;
    }

    /**
     * Whether the user may change a verification after it has been marked Completed.
     */
    public function canEditCompleted(User $user, Client|string $client): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        $clientId = $client instanceof Client ? $client->getKey() : $client;

        return DB::table('client_user')
            ->where('user_id', $user->getKey())
            ->where('client_id', $clientId)
            ->where('can_edit_completed', true)
            ->exists();
    }
}
