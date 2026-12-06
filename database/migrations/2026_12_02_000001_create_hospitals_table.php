<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Destination tables that pointed at the generic facilities table before
     * hospitals had their own directory.
     *
     * @var array<string, string>
     */
    private const DESTINATION_COLUMNS = [
        'incidents' => 'hospital_id',
        'pcr_reports' => 'endorsed_hospital_id',
    ];

    public function up(): void
    {
        Schema::create('hospitals', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_verified')->default(false);
            $table->string('source', 20)->default('manual');
            $table->string('osm_id', 40)->nullable()->unique();
            $table->timestamps();
            $table->index(['is_active', 'name']);
        });

        $this->copyCuratedHospitals();

        foreach (self::DESTINATION_COLUMNS as $table => $column) {
            $this->repointToHospitals($table, $column);
        }
    }

    public function down(): void
    {
        foreach (self::DESTINATION_COLUMNS as $table => $column) {
            Schema::table($table, function (Blueprint $blueprint) use ($column): void {
                $blueprint->dropForeign([$column]);
            });

            Schema::table($table, function (Blueprint $blueprint) use ($column): void {
                $blueprint->foreign($column)->references('id')->on('facilities')->nullOnDelete();
            });
        }

        Schema::dropIfExists('hospitals');
    }

    /**
     * Carry the hospitals already curated in the facilities table across, so
     * existing incidents keep pointing at the same destination.
     */
    private function copyCuratedHospitals(): void
    {
        if (! Schema::hasTable('facilities')) {
            return;
        }

        $now = now();

        DB::table('facilities')
            ->where('type', 'hospital')
            ->orderBy('id')
            ->each(function (object $facility) use ($now): void {
                DB::table('hospitals')->insert([
                    'id' => $facility->id,
                    'name' => $facility->name,
                    'address' => $facility->address,
                    'phone' => $facility->phone,
                    'latitude' => $facility->latitude,
                    'longitude' => $facility->longitude,
                    'is_active' => true,
                    'is_verified' => true,
                    'source' => 'manual',
                    'osm_id' => null,
                    'created_at' => $facility->created_at ?? $now,
                    'updated_at' => $facility->updated_at ?? $now,
                ]);
            });
    }

    /**
     * Move a destination foreign key from facilities to hospitals.
     */
    private function repointToHospitals(string $table, string $column): void
    {
        Schema::table($table, function (Blueprint $blueprint) use ($column): void {
            $blueprint->dropForeign([$column]);
        });

        Schema::table($table, function (Blueprint $blueprint) use ($column): void {
            $blueprint->foreign($column)->references('id')->on('hospitals')->nullOnDelete();
        });
    }
};
