<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monthly_reports', function (Blueprint $table) {
            $table->id();
            $table->string('title');                       // e.g. Incident Report of Emergency Response
            $table->date('period_start');
            $table->date('period_end');
            $table->string('prepared_by')->nullable();
            $table->string('prepared_by_position')->nullable();
            $table->string('approved_by')->nullable();
            $table->string('approved_by_position')->nullable();
            $table->enum('status', ['draft', 'approved'])->default('draft');
            $table->timestamps();
            $table->unique(['period_start', 'period_end']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_reports');
    }
};
