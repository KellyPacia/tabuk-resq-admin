<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}?v=2">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}?v=2">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v=2">
    <title>TABUK RESQ - Incident {{ $incident->reference_no }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; margin: 15mm; }
        h1 { font-size: 16px; text-align: center; margin: 0; }
        h2 { font-size: 12px; margin: 10px 0 4px; border-bottom: 1px solid #888; }
        table { width: 100%; border-collapse: collapse; margin: 4px 0 8px; }
        th, td { border: 1px solid #888; padding: 3px 5px; }
        .header { text-align: center; margin-bottom: 10px; }
        .muted { color: #555; font-size: 10px; }
        @media print { @page { size: A4; margin: 12mm; } body { margin: 0; } }
    </style>
</head>
<body>
    <div class="header">
        <strong>CDRRMO TABUK CITY, KALINGA</strong><br>
        <span class="muted">Incident Report</span>
    </div>
    <h1>{{ $incident->reference_no }}</h1>

    <h2>Summary</h2>
    <table>
        <tr><th>Accident type</th><td>{{ $incident->accident_type }}</td><th>Severity</th><td>{{ $incident->severity ?? '—' }}</td></tr>
        <tr><th>Status</th><td>{{ $incident->status }}</td><th>SOS</th><td>{{ $incident->is_sos ? 'Yes' : 'No' }}</td></tr>
        <tr><th>Barangay</th><td>{{ $incident->barangay?->name ?? '—' }}</td><th>Location</th><td>{{ $incident->scene_location ?? '—' }}</td></tr>
        <tr><th>Reporter</th><td>{{ $incident->caller_name ?? '—' }}</td><th>Reporter phone</th><td>{{ $incident->caller_phone ?? '—' }}</td></tr>
        <tr><th>Reported at</th><td>{{ $incident->reported_at?->format('M j, Y g:i A') ?? '—' }}</td><th>Casualties</th><td>{{ $incident->casualties_count ?? 'Unknown' }}</td></tr>
        <tr><th>Responder</th><td>{{ $incident->assignee?->name ?? '—' }}</td><th>Responder phone</th><td>{{ $incident->assignee?->phone ?? '—' }}</td></tr>
        <tr><th>Hospital</th><td colspan="3">{{ $incident->hospital?->name ?? '—' }}</td></tr>
        <tr><th>Description</th><td colspan="3">{{ $incident->cause_of_incident ?? '—' }}</td></tr>
    </table>

    @if($incident->photo_path)
        <h2>Photo</h2>
        <p class="muted">Photo path: {{ $incident->photo_path }}</p>
    @endif

    @if($incident->documentationPhotos->isNotEmpty())
        <h2>Scene documentation</h2>
        @foreach($incident->documentationPhotos as $photo)
            <div style="margin-bottom:8px;">
                <img src="{{ public_path('storage/'.$photo->path) }}" style="max-width:100%;max-height:200px;" alt="{{ $photo->caption }}"><br>
                <span class="muted">{{ $photo->caption }} {{ $photo->uploader?->name }} {{ $photo->created_at?->format('M j, Y g:i A') }}</span>
            </div>
        @endforeach
    @endif

    <h2>Status timeline</h2>
    <table>
        <thead><tr><th>Status</th><th>When</th><th>By</th><th>Note</th></tr></thead>
        <tbody>
        @foreach($incident->statusHistory as $entry)
            <tr>
                <td>{{ $entry->to_status }}</td>
                <td>{{ $entry->changed_at?->format('M j, Y g:i A') ?? '—' }}</td>
                <td>{{ $entry->user?->name ?? '—' }}</td>
                <td>{{ $entry->note ?? '' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</body>
</html>