<?php

namespace App\Actions\Worklist;

use App\Enums\VerificationStatus;
use App\Services\Worklist\DueDates;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Works out every open verification's due date again, after the working days
 * or the due-date lead time change in Settings. Finished work has no due date.
 * Returns how many due dates moved.
 */
final class RecalculateDueDates
{
    public function __construct(private readonly DueDates $dueDates) {}

    public function __invoke(): int
    {
        $this->dueDates->refresh();
        $moved = 0;

        DB::table('verification_records')
            ->whereIn('status', [VerificationStatus::Draft->value, VerificationStatus::Pending->value])
            ->select(['id', 'date_of_service', 'created_at', 'due_on'])
            ->chunkById(500, function ($rows) use (&$moved): void {
                foreach ($rows as $row) {
                    $due = $this->dueDates->dueOn($row->date_of_service, CarbonImmutable::parse($row->created_at, 'UTC'));
                    if ($due !== substr((string) $row->due_on, 0, 10)) {
                        DB::table('verification_records')->where('id', $row->id)->update(['due_on' => $due]);
                        $moved++;
                    }
                }
            });

        return $moved;
    }
}
