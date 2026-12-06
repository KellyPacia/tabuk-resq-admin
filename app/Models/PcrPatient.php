<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PcrPatient extends Model
{
    protected $guarded = [];

    // Patient health details are encrypted at rest (uses APP_KEY).
    protected function casts(): array
    {
        return [
            'religion' => 'encrypted',
            'signs_symptoms' => 'encrypted',
            'allergies' => 'encrypted',
            'medication' => 'encrypted',
            'past_history' => 'encrypted',
            'last_intake' => 'encrypted',
            'events' => 'encrypted',
            'remarks' => 'encrypted',
            'injury_description' => 'encrypted',
            'refusal_reason' => 'encrypted',
            'refused_evaluation' => 'boolean',
            'refused_treatment' => 'boolean',
            'refused_transport' => 'boolean',
            'refusal_datetime' => 'datetime',
        ];
    }

    public function report()
    {
        return $this->belongsTo(PcrReport::class, 'pcr_report_id');
    }

    public function vitalSigns()
    {
        return $this->hasMany(PcrVitalSign::class);
    }

    public function injuries()
    {
        return $this->belongsToMany(InjuryType::class, 'pcr_patient_injuries')
            ->withPivot(['body_view', 'mark_x', 'mark_y']);
    }

    public function interventions()
    {
        return $this->belongsToMany(InterventionType::class, 'pcr_patient_interventions')
            ->withPivot('specify');
    }
}
