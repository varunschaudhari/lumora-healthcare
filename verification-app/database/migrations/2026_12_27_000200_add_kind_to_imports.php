<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What an import creates (Phase 9): `history` (past verifications, the
     * Google Sheets migration) or `schedule` (a practice's appointments, as
     * Pending verifications for the worklist). Earlier imports are history.
     */
    public function up(): void
    {
        Schema::table('imports', function (Blueprint $table) {
            $table->string('kind', 10)->default('history')->after('client_id');
            $table->index(['kind', 'client_id', 'created_at'], 'imports_kind_client_created');
        });
    }

    public function down(): void
    {
        Schema::table('imports', function (Blueprint $table) {
            $table->dropIndex('imports_kind_client_created');
            $table->dropColumn('kind');
        });
    }
};
