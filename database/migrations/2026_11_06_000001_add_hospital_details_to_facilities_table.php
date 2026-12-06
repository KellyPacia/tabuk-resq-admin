<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            $table->string('level')->nullable()->after('name');
            $table->enum('ownership', ['government', 'private'])->nullable()->after('level');
            $table->unsignedSmallInteger('bed_capacity')->nullable()->after('ownership');
            $table->string('email')->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            $table->dropColumn(['level', 'ownership', 'bed_capacity', 'email']);
        });
    }
};
