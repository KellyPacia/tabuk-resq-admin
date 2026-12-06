<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}?v=2">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}?v=2">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v=2">
    <title>TABUK RESQ - PCR {{ $incident->reference_no }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; margin: 15mm; }
        h1 { font-size: 16px; text-align: center; margin: 0; }
        h2 { font-size: 12px; margin: 10px 0 4px; border-bottom: 1px solid #888; }
        table { width: 100%; border-collapse: collapse; margin: 4px 0 8px; }
        th, td { border: 1px solid #888; padding: 3px 5px; }
        .header { text-align: center; margin-bottom: 10px; }
        .sig { margin-top: 30px; display: flex; justify-content: space-between; }
        .sig div { width: 45%; text-align: center; border-top: 1px solid #111; padding-top: 4px; }
        @media print { @page { size: A4; margin: 12mm; } body { margin: 0; } }
    </style>
</head>
<body>
    <div class="header">
        <strong>CDRRMO TABUK CITY, KALINGA</strong><br>
        <span style="font-size:10px;">Patient Care Report (PCR)</span>
    </div>
    <h1>Incident Reference: {{ $incident->reference_no }}</h1>

    @php $pcr = $incident->pcrReport; @endphp

    <h2>Dispatch information</h2>
    <table>
        <tr><th>Date of incident</th><td>{{ $pcr?->date_of_incident?->format('M j, Y') ?? '—' }}</td><th>Time of call</th><td>{{ $pcr?->time_of_call ?? '—' }}</td></tr>
        <tr><th>Caller</th><td>{{ $pcr?->caller_name ?? $incident->caller_name ?? '—' }}</td><th>Concern</th><td>{{ $pcr?->concern ?? '—' }}</td></tr>
        <tr><th>Scene location</th><td colspan="3">{{ $pcr?->scene_location ?? $incident->scene_location ?? '—' }}</td></tr>
        <tr><th>Ambulance</th><td>{{ $pcr?->ambulance?->unit_name ?? '—' }}</td><th>Team</th><td>{{ $pcr?->team?->name ?? '—' }}</td></tr>
        <tr><th>Time en route scene</th><td>{{ $pcr?->time_en_route_scene ?? '—' }}</td><th>Time arrived scene</th><td>{{ $pcr?->time_arrived_scene ?? '—' }}</td></tr>
        <tr><th>Time en route hospital</th><td>{{ $pcr?->time_en_route_hospital ?? '—' }}</td><th>Time arrived hospital</th><td>{{ $pcr?->time_arrived_hospital ?? '—' }}</td></tr>
        <tr><th>Tag</th><td>{{ $pcr?->tag ?? '—' }}</td><th>Emergency type</th><td>{{ $pcr?->emergency_type ?? '—' }}</td></tr>
    </table>

    @foreach($pcr?->patients ?? [] as $patient)
        <h2>Patient details</h2>
        <table>
            <tr><th>Name</th><td>{{ $patient->name }}</td><th>Age</th><td>{{ $patient->age }}</td><th>Gender</th><td>{{ $patient->gender }}</td></tr>
            <tr><th>Civil status</th><td>{{ $patient->civil_status }}</td><th>Religion</th><td>{{ $patient->religion }}</td><th>Address</th><td>{{ $patient->address }}</td></tr>
            <tr><th>Condition</th><td>{{ $patient->condition_status }}</td><th>Allergies</th><td>{{ $patient->allergies }}</td><th>Medication</th><td>{{ $patient->medication }}</td></tr>
            <tr><th>Past history</th><td colspan="2">{{ $patient->past_history }}</td><th>Signs & symptoms</th><td colspan="2">{{ $patient->signs_symptoms }}</td></tr>
            <tr><th>Events</th><td colspan="2">{{ $patient->events }}</td><th>Remarks</th><td colspan="2">{{ $patient->remarks }}</td></tr>
            <tr><th>Last intake</th><td colspan="5">{{ $patient->last_intake }}</td></tr>
        </table>

        <h2>Vital signs</h2>
        <table>
            <thead><tr><th>Time</th><th>BP</th><th>PR</th><th>RR</th><th>Temp</th><th>SpO2</th><th>GCS</th></tr></thead>
            <tbody>
            @foreach($patient->vitalSigns as $vs)
                <tr>
                    <td>{{ $vs->recorded_time }}</td>
                    <td>{{ $vs->bp }}</td>
                    <td>{{ $vs->pulse }}</td>
                    <td>{{ $vs->respiration }}</td>
                    <td>{{ $vs->temp }}</td>
                    <td>{{ $vs->spo2 }}</td>
                    <td>{{ $vs->gcs }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>

        <h2>Injuries</h2>
        <p>{{ $patient->injuries->pluck('name')->implode(', ') ?: '—' }}</p>
        @if($patient->injury_description)
            <p>{{ $patient->injury_description }}</p>
        @endif

        <h2>Interventions</h2>
        <p>{{ $patient->interventions->map(fn($i) => $i->name.($i->pivot->specify ? ' ('.$i->pivot->specify.')' : ''))->implode(', ') ?: '—' }}</p>
    @endforeach

    <h2>Endorsement to hospital</h2>
    <table>
        <tr><th>Hospital</th><td>{{ $pcr?->endorsedHospital?->name ?? '—' }}</td><th>Endorsed by</th><td>{{ $pcr?->endorsed_by ?? '—' }}</td></tr>
        <tr><th>Endorsed date</th><td>{{ $pcr?->endorsed_date?->format('M j, Y') ?? '—' }}</td><th>Endorsed time</th><td>{{ $pcr?->endorsed_time ?? '—' }}</td></tr>
        <tr><th>Received by</th><td colspan="3">{{ $pcr?->received_by ?? '—' }}</td></tr>
    </table>

    <h2>Crew</h2>
    <table>
        <thead><tr><th>Name</th><th>Role</th></tr></thead>
        <tbody>
        @foreach($pcr?->crew ?? [] as $c)
            <tr><td>{{ $c->name ?? $c->user?->name }}</td><td>{{ $c->crew_role }}</td></tr>
        @endforeach
        </tbody>
    </table>

    @if($pcr?->refused_evaluation || $pcr?->refused_treatment || $pcr?->refused_transport)
        <h2>Refusal</h2>
        <p>{{ $pcr?->refusal_name }} — {{ $pcr?->refusal_reason }}</p>
    @endif

    <div class="sig">
        <div>Team leader<br><span class="muted">{{ $pcr?->noted_by_team_leader ?? '' }}</span></div>
        <div>Receiving staff<br><span class="muted">{{ $pcr?->received_by ?? '' }}</span></div>
    </div>
</body>
</html>