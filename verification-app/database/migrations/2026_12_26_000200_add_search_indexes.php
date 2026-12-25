<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the universal search (Phase 4): first-name prefix search on
 * patients and subscribers (last names were already indexed), and group
 * name prefix search on verifications.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->index(['client_id', 'first_name'], 'patients_client_first_name');
        });

        Schema::table('subscribers', function (Blueprint $table) {
            $table->index(['client_id', 'first_name'], 'subscribers_client_first_name');
        });

        Schema::table('verification_records', function (Blueprint $table) {
            $table->index(['client_id', 'group_name'], 'vr_client_group_name');
        });
    }

    public function down(): void
    {
        Schema::table('verification_records', function (Blueprint $table) {
            $table->dropIndex('vr_client_group_name');
        });

        Schema::table('subscribers', function (Blueprint $table) {
            $table->dropIndex('subscribers_client_first_name');
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->dropIndex('patients_client_first_name');
        });
    }
};
