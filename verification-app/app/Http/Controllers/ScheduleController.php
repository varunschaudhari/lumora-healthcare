<?php

namespace App\Http\Controllers;

use App\Enums\ImportKind;
use App\Http\Controllers\Imports\ImportWorkflow;

/**
 * Importing a practice's appointment schedule: each appointment becomes a
 * Pending verification, unassigned, due before the appointment, for the
 * worklist. Admins import for any practice; staff for their own (other
 * practices' schedules are "not found"). The steps are in ImportWorkflow.
 */
class ScheduleController extends ImportWorkflow
{
    protected function kind(): ImportKind
    {
        return ImportKind::Schedule;
    }

    protected function routes(): string
    {
        return 'schedules';
    }

    protected function pages(): string
    {
        return 'schedules';
    }
}
