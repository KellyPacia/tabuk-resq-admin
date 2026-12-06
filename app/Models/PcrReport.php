<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PcrReport extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'date_of_incident' => 'date',
            'endorsed_date' => 'date',
            'submitted_at' => 'datetime',
        ];
    }

    public function incident()
    {
        return $this->belongsTo(Incident::class);
    }

    public function ambulance()
    {
        return $this->belongsTo(Ambulance::class);
    }

    public function team()
    {
        return $this->belongsTo(ResponderTeam::class, 'team_id');
    }

    public function endorsedHospital()
    {
        return $this->belongsTo(Hospital::class, 'endorsed_hospital_id');
    }

    public function submittedBy()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function patients()
    {
        return $this->hasMany(PcrPatient::class);
    }

    public function crew()
    {
        return $this->hasMany(PcrCrew::class);
    }
}
