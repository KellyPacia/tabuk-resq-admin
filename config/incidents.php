<?php

return [
    'duplicate_radius_meters' => (int) env('INCIDENT_DUPLICATE_RADIUS_METERS', 150),
    'duplicate_window_hours' => (int) env('INCIDENT_DUPLICATE_WINDOW_HOURS', 3),
];