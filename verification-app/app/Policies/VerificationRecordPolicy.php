<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VerificationRecord;
use App\Services\Access\ClientAccess;

/**
 * Who may change a verification. Seeing one is decided by practice access:
 * a record from a practice the user can't see is "not found" (404).
 */
class VerificationRecordPolicy
{
    public function __construct(private readonly ClientAccess $access) {}

    /**
     * Anyone who can see the record may edit it until it is Completed. After
     * that, only admins and staff allowed to edit completed records for that
     * practice may.
     */
    public function update(User $user, VerificationRecord $record): bool
    {
        if (! $this->access->canAccess($user, $record->client_id)) {
            return false;
        }

        return ! $record->isCompleted() || $this->access->canEditCompleted($user, $record->client_id);
    }

    /**
     * Attaching or removing files follows the same rule as editing.
     */
    public function manageDocuments(User $user, VerificationRecord $record): bool
    {
        return $this->update($user, $record);
    }
}
