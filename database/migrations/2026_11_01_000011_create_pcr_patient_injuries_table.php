<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pcr_patient_injuries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pcr_patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('injury_type_id')->constrained();
            $table->enum('body_view', ['front', 'back'])->nullable();
            $table->decimal('mark_x', 5, 2)->nullable(); // position on the body diagram (0-100 %)
            $table->decimal('mark_y', 5, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pcr_patient_injuries');
    }
};
