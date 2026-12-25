<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ImportKind;
use App\Http\Controllers\Imports\ImportWorkflow;

/**
 * Admins only (Settings → Data import): importing past verifications from
 * spreadsheets, the Google Sheets migration. The steps are in ImportWorkflow.
 */
class ImportController extends ImportWorkflow
{
    protected function kind(): ImportKind
    {
        return ImportKind::History;
    }

    protected function routes(): string
    {
        return 'settings.imports';
    }

    protected function pages(): string
    {
        return 'settings/imports';
    }
}
