<?php

namespace App\Enums;

/**
 * One spreadsheet row: not checked yet, ready, an error (skipped), a
 * possible duplicate patient (waiting for a decision), imported, skipped
 * by decision, or (schedules) left out because the patient already has a
 * verification for that date of service.
 */
enum ImportRowStatus: string
{
    case Unchecked = 'unchecked';
    case Valid = 'valid';
    case Error = 'error';
    case PossibleDuplicate = 'possible_duplicate';
    case Imported = 'imported';
    case Skipped = 'skipped';
    case AlreadyRequested = 'already_requested';
}
