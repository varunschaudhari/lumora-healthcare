<?php

use App\Services\Worklist\DueDates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The worklist (Phase 8): who is working on a verification, when it's
     * due, and when a failed one comes back for another try.
     *
     * - assigned_to: the person working on it (null = unassigned).
     * - due_on: for open work (draft, pending), set by the app from the date
     *   of service and the working days in Settings.
     * - retry_on: for a failed verification, the day it comes back.
     * - attempt: 1 for a first try; a retry of a failed verification is the
     *   failed one's attempt + 1.
     */
    public function up(): void
    {
        Schema::table('verification_records', function (Blueprint $table) {
            $table->unsignedTinyInteger('attempt')->default(1)->after('previous_verification_id');
            $table->date('due_on')->nullable()->after('date_of_service');
            $table->date('retry_on')->nullable()->after('failure_comment');
            $table->foreignUlid('assigned_to')->nullable()->after('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('assigned_at')->nullable()->after('assigned_to');

            $table->index(['assigned_to', 'status', 'due_on'], 'vr_assignee_status_due');
            $table->index(['client_id', 'status', 'due_on'], 'vr_client_status_due');
            $table->index(['client_id', 'status', 'retry_on'], 'vr_client_status_retry');
        });

        DB::statement("ALTER TABLE verification_records ADD CONSTRAINT vr_retry_only_failed CHECK (retry_on IS NULL OR status = 'failed')");
        DB::statement('ALTER TABLE verification_records ADD CONSTRAINT vr_attempt_positive CHECK (attempt >= 1)');

        // Open work from before the worklist: due dates from the same rule as
        // new records, and assigned to whoever started it (imports stay unassigned).
        $dueDates = app(DueDates::class);
        DB::table('verification_records')
            ->whereIn('status', ['draft', 'pending'])
            ->select(['id', 'date_of_service', 'created_at', 'created_by', 'source'])
            ->chunkById(500, function ($rows) use ($dueDates): void {
                foreach ($rows as $row) {
                    $manual = $row->source === 'manual' && $row->created_by !== null;
                    DB::table('verification_records')->where('id', $row->id)->update([
                        'due_on' => $dueDates->dueOn($row->date_of_service, CarbonImmutable::parse($row->created_at, 'UTC')),
                        'assigned_to' => $manual ? $row->created_by : null,
                        'assigned_at' => $manual ? $row->created_at : null,
                    ]);
                }
            });
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE verification_records DROP CONSTRAINT vr_retry_only_failed');
        DB::statement('ALTER TABLE verification_records DROP CONSTRAINT vr_attempt_positive');

        Schema::table('verification_records', function (Blueprint $table) {
            // The foreign key first: MySQL won't drop the index it uses.
            $table->dropForeign(['assigned_to']);
            $table->dropIndex('vr_assignee_status_due');
            $table->dropIndex('vr_client_status_due');
            $table->dropIndex('vr_client_status_retry');
            $table->dropColumn(['attempt', 'due_on', 'retry_on', 'assigned_to', 'assigned_at']);
        });
    }
};
