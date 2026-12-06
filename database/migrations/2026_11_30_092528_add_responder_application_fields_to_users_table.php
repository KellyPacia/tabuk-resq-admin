<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('responder_status', 20)->default('none')->after('role')->index();
            $table->string('responder_id_number')->nullable()->after('responder_status');
            $table->string('responder_agency')->nullable()->after('responder_id_number');
            $table->foreignId('responder_reviewed_by')->nullable()->after('responder_agency')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('responder_reviewed_at')->nullable()->after('responder_reviewed_by');
            $table->text('responder_reject_reason')->nullable()->after('responder_reviewed_at');
        });

        // Staff accounts that already hold the responder role are treated as approved.
        DB::table('users')
            ->where('role', 'dispatcher')
            ->update(['responder_status' => 'approved']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('responder_reviewed_by');
            $table->dropColumn([
                'responder_status',
                'responder_id_number',
                'responder_agency',
                'responder_reviewed_at',
                'responder_reject_reason',
            ]);
        });
    }
};
