<?php

namespace App\Enums;

/**
 * One spreadsheet row: not checked yet, ready, an error (skipped), a
 * possible duplicate patient (waiting for a decision), imported, or skipped
 * by decision.
 */
enum ImportRowStatus: string
{
    case Unchecked = 'unchecked';
    case Valid = 'valid';
    case Error = 'error';
    case PossibleDuplicate = 'possible_duplicate';
    case Imported = 'imported';
    case Skipped = 'skipped';
}
