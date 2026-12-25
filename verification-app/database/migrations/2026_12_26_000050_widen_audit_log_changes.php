<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The encrypted "changes" of one audit entry can exceed TEXT's 64 KB: a
 * full form at its largest allowed size, encrypted, is a few hundred KB.
 * MEDIUMTEXT holds up to 16 MB.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->mediumText('changes')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->text('changes')->nullable()->change();
        });
    }
};
