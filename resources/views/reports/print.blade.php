<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}?v=2">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}?v=2">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v=2">
    <title>TABUK RESQ - {{ $data['report']['title'] }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; margin: 20mm; }
        h1, h2, h3 { margin: 0 0 6px; }
        h1 { font-size: 18px; }
        h2 { font-size: 14px; margin-top: 12px; }
        table { width: 100%; border-collapse: collapse; margin: 6px 0 12px; }
        th, td { border: 1px solid #888; padding: 4px 6px; }
        th { background: #eee; }
        .summary { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin: 8px 0; }
        .card { border: 1px solid #888; padding: 6px; }
        .muted { color: #555; font-size: 10px; }
        @media print { @page { size: A4; margin: 15mm; } body { margin: 0; } }
    </style>
</head>
<body>
    <div style="text-align:center; margin-bottom:10px;">
        <strong>CDRRMO TABUK CITY, KALINGA</strong><br>
        <span class="muted">Emergency Response Report</span>
    </div>
    <h1>{{ $data['report']['title'] }}</h1>
    <p class="muted">Period: {{ $data['report']['period'] }} &nbsp;|&nbsp; Prepared by: {{ $data['report']['generated_by'] ?? '—' }} &nbsp;|&nbsp; Generated: {{ $data['report']['generated_at'] }}</p>

    <h2>Summary</h2>
    <div class="summary">
        <div class="card"><strong>Total incidents</strong><br>{{ $data['summary']['total_incidents'] }}</div>
        <div class="card"><strong>Total patients</strong><br>{{ $data['summary']['total_patients'] }}</div>
        <div class="card"><strong>Resolved</strong><br>{{ $data['summary']['resolved'] }}</div>
        <div class="card"><strong>Cancelled</strong><br>{{ $data['summary']['cancelled'] }}</div>
        <div class="card"><strong>SOS count</strong><br>{{ $data['summary']['sos_count'] }}</div>
        <div class="card"><strong>Avg response time (min)</strong><br>{{ $data['summary']['avg_response_time'] ?? '—' }}</div>
        <div class="card"><strong>Avg time to hospital (min)</strong><br>{{ $data['summary']['avg_time_to_hospital'] ?? '—' }}</div>
    </div>

    <h2>By accident type</h2>
    <table>
        <thead><tr><th>Type</th><th>Count</th><th>%</th><th>Patients</th><th>Minor</th><th>Serious</th><th>Life threatening</th></tr></thead>
        <tbody>
        @foreach($data['by_accident_type'] as $row)
            <tr>
                <td>{{ $row['label'] }}</td>
                <td>{{ $row['count'] }}</td>
                <td>{{ $row['percentage'] }}%</td>
                <td>{{ $row['patients'] }}</td>
                <td>{{ $row['minor'] }}</td>
                <td>{{ $row['serious'] }}</td>
                <td>{{ $row['life_threatening'] }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <h2>By severity</h2>
    <table><thead><tr><th>Severity</th><th>Count</th></tr></thead><tbody>
    @foreach($data['by_severity'] as $row)
        <tr><td>{{ $row['severity'] }}</td><td>{{ $row['count'] }}</td></tr>
    @endforeach
    </tbody></table>

    <h2>By barangay</h2>
    <table><thead><tr><th>Barangay</th><th>Count</th></tr></thead><tbody>
    @foreach($data['by_barangay'] as $row)
        <tr><td>{{ $row['barangay'] }}</td><td>{{ $row['count'] }}</td></tr>
    @endforeach
    </tbody></table>

    <h2>By status</h2>
    <table><thead><tr><th>Status</th><th>Count</th></tr></thead><tbody>
    @foreach($data['by_status'] as $row)
        <tr><td>{{ $row['status'] }}</td><td>{{ $row['count'] }}</td></tr>
    @endforeach
    </tbody></table>

    <h2>By injury type</h2>
    <table><thead><tr><th>Injury</th><th>Count</th></tr></thead><tbody>
    @foreach($data['by_injury_type'] as $row)
        <tr><td>{{ $row['injury'] }}</td><td>{{ $row['count'] }}</td></tr>
    @endforeach
    </tbody></table>

    @if($data['type'] === 'annual' && isset($data['annual']))
        <h2>Month-by-month incidents</h2>
        <table>
            <thead>
                <tr><th>Month</th>@foreach(array_keys(\App\Support\ReportBuilder::ACCIDENT_TYPES) as $t)<th>{{ \App\Support\ReportBuilder::ACCIDENT_TYPES[$t] }}</th>@endforeach<th>Total</th></tr>
            </thead>
            <tbody>
            @foreach($data['annual']['monthly'] as $row)
                <tr>
                    <td>{{ $row['month'] }}</td>
                    @foreach(array_keys(\App\Support\ReportBuilder::ACCIDENT_TYPES) as $t)
                        <td>{{ $row[$t] }}</td>
                    @endforeach
                    <td>{{ $row['total'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <p>Busiest month: {{ $data['annual']['busiest_month'] }} ({{ $data['annual']['busiest_month_count'] }})</p>
        <p>Busiest barangay: {{ $data['annual']['busiest_barangay'] }} ({{ $data['annual']['busiest_barangay_count'] }})</p>
        @if($data['annual']['yoy_change'] !== null)
            <p>Year-over-year change: {{ $data['annual']['yoy_change'] }}%</p>
        @endif
    @endif

    <h2>Incidents included</h2>
    @foreach($data['by_accident_type'] as $row)
        <h3>{{ $row['label'] }} ({{ $row['count'] }})</h3>
        <table>
            <thead><tr><th>Reference</th><th>Date</th><th>Barangay</th><th>Severity</th><th>Status</th><th>Responder</th></tr></thead>
            <tbody>
            @foreach($row['incidents'] as $inc)
                <tr>
                    <td>{{ $inc['reference_no'] }}</td>
                    <td>{{ $inc['date'] }}</td>
                    <td>{{ $inc['barangay'] }}</td>
                    <td>{{ $inc['severity'] }}</td>
                    <td>{{ $inc['status'] }}</td>
                    <td>{{ $inc['responder'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endforeach
</body>
</html>