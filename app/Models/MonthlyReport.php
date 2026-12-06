<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MonthlyReport extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'generated_by' => 'integer',
        ];
    }

    /**
     * One row per patient, with the same columns as the paper report:
     * Name, Age, Gender, Address, Cause of Incident, Injury, Date, No. of Casualty,
     * Name of Caller, Scene Location, Ambulance Used, Team.
     */
    public function rows()
    {
        return PcrPatient::query()
            ->join('pcr_reports', 'pcr_reports.id', '=', 'pcr_patients.pcr_report_id')
            ->join('incidents', 'incidents.id', '=', 'pcr_reports.incident_id')
            ->leftJoin('ambulances', 'ambulances.id', '=', 'incidents.ambulance_id')
            ->leftJoin('responder_teams', 'responder_teams.id', '=', 'incidents.team_id')
            ->whereBetween('incidents.reported_at', [
                $this->period_start->copy()->startOfDay(),
                $this->period_end->copy()->endOfDay(),
            ])
            ->orderBy('incidents.reported_at')
            ->select([
                'pcr_patients.*',
                'incidents.cause_of_incident',
                'incidents.reported_at as incident_date',
                'incidents.casualties_count',
                'incidents.patients_count as casualty_count',
                'incidents.caller_name',
                'incidents.source as caller_type',
                'incidents.scene_location',
                'ambulances.unit_name as ambulance_used',
                'responder_teams.name as team',
            ])
            ->get();
    }
}
