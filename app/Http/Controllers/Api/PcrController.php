<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\IncidentResource;
use App\Models\Hospital;
use App\Models\Incident;
use App\Models\InjuryType;
use App\Models\InterventionType;
use App\Models\PcrCrew;
use App\Models\PcrPatient;
use App\Models\PcrReport;
use App\Models\PcrVitalSign;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class PcrController extends Controller
{
    /**
     * Save the patient care report submitted from the field.
     */
    public function store(Request $request, Incident $incident): JsonResponse
    {
        abort_unless($incident->isAssignedTo($request->user()), 403, __('This incident is not assigned to you.'));

        foreach (['crew', 'injuries', 'interventions'] as $field) {
            if ($request->has($field) && is_string($request->input($field))) {
                $request->merge([$field => $this->stringToList($request->input($field))]);
            }
        }

        $validated = $request->validate([
            'date' => ['nullable', 'date'],
            'time_called' => ['nullable', 'string', 'max:10'],
            'time_arrived' => ['nullable', 'string', 'max:10'],
            'place' => ['nullable', 'string', 'max:255'],
            'vehicle' => ['nullable', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:255'],
            'civil' => ['nullable', 'string', 'max:30'],
            'age' => ['nullable', 'integer', 'min:0', 'max:150'],
            'gender' => ['nullable', 'string', 'max:20'],
            'religion' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'condition' => ['nullable', 'string', 'max:100'],
            'signs' => ['nullable', 'string'],
            'allergies' => ['nullable', 'string'],
            'medication' => ['nullable', 'string'],
            'past' => ['nullable', 'string'],
            'intake' => ['nullable', 'string'],
            'events' => ['nullable', 'string'],
            'remarks' => ['nullable', 'string'],
            'injuries' => ['nullable', 'array'],
            'injuries.*' => ['string', 'max:100'],
            'interventions' => ['nullable', 'array'],
            'interventions.*' => ['string', 'max:100'],
            'vs_time' => ['nullable', 'string', 'max:10'],
            'bp' => ['nullable', 'string', 'max:15'],
            'pr' => ['nullable', 'integer', 'min:0', 'max:300'],
            'rr' => ['nullable', 'integer', 'min:0', 'max:200'],
            'temp' => ['nullable', 'numeric', 'between:20,50'],
            'spo2' => ['nullable', 'integer', 'min:0', 'max:100'],
            'gcs' => ['nullable', 'integer', 'min:3', 'max:15'],
            'hospital' => ['nullable', 'string', 'max:255'],
            'received_by' => ['nullable', 'string', 'max:255'],
            'endorse_time' => ['nullable', 'string', 'max:10'],
            'refusal_name' => ['nullable', 'string', 'max:255'],
            'refusal_reason' => ['nullable', 'string'],
            'team_leader' => ['nullable', 'string', 'max:255'],
            'crew' => ['nullable', 'array'],
        ]);

        [$report, $patient] = DB::transaction(function () use ($request, $incident, $validated): array {
            $report = PcrReport::query()->updateOrCreate(
                ['incident_id' => $incident->id],
                [
                    'status' => 'submitted',
                    'date_of_incident' => isset($validated['date'])
                        ? Carbon::parse($validated['date'])->toDateString()
                        : $incident->reported_at?->toDateString(),
                    'time_of_call' => $this->time($validated['time_called'] ?? null)
                        ?? $incident->reported_at?->format('H:i:s'),
                    'caller_name' => $incident->caller_name,
                    'concern' => $incident->concern,
                    'scene_location' => $validated['place'] ?? $incident->scene_location,
                    'vehicle' => $validated['vehicle'] ?? null,
                    'ambulance_id' => $incident->ambulance_id,
                    'team_id' => $incident->team_id,
                    'time_arrived_scene' => $this->time($validated['time_arrived'] ?? null),
                    'endorsed_hospital_id' => $this->hospitalId($validated['hospital'] ?? null),
                    'endorsed_time' => $this->time($validated['endorse_time'] ?? null),
                    'received_by' => $validated['received_by'] ?? null,
                    'noted_by_team_leader' => $validated['team_leader'] ?? null,
                    'submitted_by' => $request->user()->id,
                    'submitted_at' => now(),
                ],
            );

            $report->patients()->delete();
            $report->crew()->delete();

            $patient = PcrPatient::create([
                'pcr_report_id' => $report->id,
                'name' => $validated['name'],
                'civil_status' => $validated['civil'] ?? null,
                'age' => $validated['age'] ?? null,
                'gender' => $validated['gender'] ?? null,
                'address' => $validated['address'] ?? null,
                'religion' => $validated['religion'] ?? null,
                'condition_status' => $validated['condition'] ?? null,
                'signs_symptoms' => $validated['signs'] ?? null,
                'allergies' => $validated['allergies'] ?? null,
                'medication' => $validated['medication'] ?? null,
                'past_history' => $validated['past'] ?? null,
                'last_intake' => $validated['intake'] ?? null,
                'events' => $validated['events'] ?? null,
                'remarks' => $validated['remarks'] ?? null,
                'refusal_name' => $validated['refusal_name'] ?? null,
                'refusal_reason' => $validated['refusal_reason'] ?? null,
            ]);

            $patient->injuries()->sync(
                collect($validated['injuries'] ?? [])
                    ->map(fn (string $name): int => InjuryType::firstOrCreate([
                        'name' => Str::limit(trim($name), 40, ''),
                    ])->id)
                    ->filter(fn (int $id) => $id > 0)
                    ->unique()
                    ->values()
                    ->all(),
            );

            $patient->interventions()->sync(
                collect($this->normalizeList($validated['interventions'] ?? null))
                    ->map(fn (string $name): int => InterventionType::firstOrCreate([
                        'name' => Str::limit($name, 40, ''),
                    ])->id)
                    ->unique()
                    ->values()
                    ->all(),
            );

            if ($this->hasVitalSigns($validated)) {
                PcrVitalSign::create([
                    'pcr_patient_id' => $patient->id,
                    'recorded_time' => $this->time($validated['vs_time'] ?? null),
                    'bp' => $validated['bp'] ?? null,
                    'pulse' => $validated['pr'] ?? null,
                    'respiration' => $validated['rr'] ?? null,
                    'temp' => $validated['temp'] ?? null,
                    'spo2' => $validated['spo2'] ?? null,
                    'gcs' => $validated['gcs'] ?? null,
                ]);
            }

            foreach ($validated['crew'] ?? [] as $member) {
                $this->storeCrewMember($report, $member);
            }

            return [$report, $patient];
        });

        return response()->json([
            'message' => __('Patient care report saved.'),
            'pcr_report_id' => $report->id,
            'pcr_patient_id' => $patient->id,
            'incident' => (new IncidentResource($incident->refresh()))->resolve(),
        ], 201);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function hasVitalSigns(array $validated): bool
    {
        foreach (['vs_time', 'bp', 'pr', 'rr', 'temp', 'spo2', 'gcs'] as $field) {
            if (isset($validated[$field]) && $validated[$field] !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Split a list-like PCR value sent as a plain string into a trimmed array.
     *
     * @return list<string>
     */
    private function stringToList(string $value): array
    {
        return collect(preg_split('/[,;\r\n]+/', $value) ?: [])
            ->map(fn (mixed $item): string => trim((string) $item))
            ->filter(fn (string $item): bool => $item !== '')
            ->values()
            ->all();
    }

    /**
     * Normalise the interventions list, which the app may send as text or an array.
     *
     * @return list<string>
     */
    private function normalizeList(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[,;\n|]+/', $value) ?: [];
        }

        if (! is_array($value)) {
            return [];
        }

        return collect($value)
            ->filter(fn (mixed $item): bool => is_string($item) && trim($item) !== '')
            ->map(fn (string $item): string => trim($item))
            ->unique()
            ->values()
            ->all();
    }

    private function storeCrewMember(PcrReport $report, mixed $member): void
    {
        $name = '';
        $role = 'responder';

        if (is_string($member)) {
            $name = trim($member);
        } elseif (is_array($member)) {
            $name = trim((string) ($member['name'] ?? ''));
            $role = (string) ($member['role'] ?? $member['crew_role'] ?? 'responder');
        }

        if ($name === '') {
            return;
        }

        PcrCrew::create([
            'pcr_report_id' => $report->id,
            'crew_role' => in_array($role, ['driver', 'spotter_logistic', 'responder'], true)
                ? $role
                : 'responder',
            'name' => Str::limit($name, 255, ''),
        ]);
    }

    private function hospitalId(?string $name): ?int
    {
        if ($name === null || trim($name) === '') {
            return null;
        }

        $name = trim($name);

        return Hospital::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->value('id')
            ?? Hospital::query()
                ->where('name', 'like', '%'.$name.'%')
                ->value('id');
    }

    private function time(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->format('H:i:s');
        } catch (Throwable) {
            return null;
        }
    }
}
