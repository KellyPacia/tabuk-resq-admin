<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $dispatcherIds = DB::table('users')
            ->where('role', 'dispatcher')
            ->pluck('id')
            ->all();

        // Revoke API tokens so migrated accounts must log in again.
        if ($dispatcherIds !== []) {
            DB::table('personal_access_tokens')
                ->where('tokenable_type', 'App\\Models\\User')
                ->whereIn('tokenable_id', $dispatcherIds)
                ->delete();

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')
                    ->whereIn('user_id', $dispatcherIds)
                    ->delete();
            }
        }

        // Mobile responders (approved applicants) keep the responder role; they are
        // never converted to citizens.
        DB::table('users')
            ->where('role', 'dispatcher')
            ->whereNotNull('responder_id_number')
            ->update([
                'role' => 'responder',
                'responder_status' => 'approved',
            ]);

        // Staff dispatcher accounts become administrators.
        DB::table('users')
            ->where('role', 'dispatcher')
            ->update([
                'role' => 'admin',
                'responder_status' => 'none',
            ]);
    }

    public function down(): void
    {
        // Irreversible role consolidation.
    }
};
