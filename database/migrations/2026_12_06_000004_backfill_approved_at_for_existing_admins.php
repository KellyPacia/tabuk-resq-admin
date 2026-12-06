<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Backfill the approval timestamp for administrators that existed before
     * the approval feature existed.
     *
     * Only administrators that existed before the approval feature are touched:
     * they have no request timestamp (only self-registration sets one) and were
     * created before this migration runs. Running it again is a no-op because
     * already-approved accounts are skipped.
     */
    public function up(): void
    {
        $cutoff = now();

        DB::table('users')
            ->where('role', 'admin')
            ->whereNull('approved_at')
            ->whereNull('requested_at')
            ->where('created_at', '<', $cutoff)
            ->update([
                'approved_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)'),
                'admin_status' => 'approved',
                'rejected_reason' => null,
            ]);
    }

    /**
     * Reverse the migrations.
     *
     * Backfilled timestamps are deliberately kept: removing them would lock
     * out the administrators this migration recovered.
     */
    public function down(): void
    {
        //
    }
};
