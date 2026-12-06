<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PcrVitalSign extends Model
{
    protected $guarded = [];

    public function patient()
    {
        return $this->belongsTo(PcrPatient::class, 'pcr_patient_id');
    }
}
