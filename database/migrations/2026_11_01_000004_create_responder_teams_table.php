<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('responder_teams', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->foreignId('ambulance_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('status', ['available', 'on_mission', 'off_duty'])->default('available');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('responder_teams');
    }
};
