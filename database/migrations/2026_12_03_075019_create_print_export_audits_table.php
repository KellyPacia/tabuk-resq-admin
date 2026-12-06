<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_export_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action'); // print, download_pdf, download_excel, export
            $table->string('resource_type'); // report, pcr, incident, incidents_list
            $table->unsignedBigInteger('resource_id')->nullable();
            $table->string('format')->nullable(); // html, pdf, xlsx, csv
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_export_audits');
    }
};
