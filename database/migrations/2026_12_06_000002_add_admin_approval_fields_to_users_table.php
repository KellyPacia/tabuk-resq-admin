<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Every account that already exists keeps working; only new web
            // registrations start as pending.
            $table->string('admin_status')->default('approved')->after('role');
            $table->foreignId('approved_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            $table->text('rejected_reason')->nullable()->after('approved_by');
            $table->timestamp('requested_at')->nullable()->after('rejected_reason');
            $table->string('requested_ip', 45)->nullable()->after('requested_at');
        });

        DB::table('users')
            ->where('role', 'admin')
            ->update(['admin_status' => 'approved']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['admin_status', 'rejected_reason', 'requested_at', 'requested_ip']);
        });
    }
};
