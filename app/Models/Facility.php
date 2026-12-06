<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Facility extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_operational' => 'boolean',
            'bed_capacity' => 'integer',
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    public function barangay()
    {
        return $this->belongsTo(Barangay::class);
    }
}
