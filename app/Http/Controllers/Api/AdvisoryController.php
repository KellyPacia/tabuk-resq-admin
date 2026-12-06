<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Advisory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdvisoryController extends Controller
{
    /**
     * Active, non-expired advisories for the whole of Tabuk, newest first.
     *
     * Citizens and responders see every active advisory regardless of which
     * barangay it targets; advisories for the user's own barangay (when they
     * have one) are surfaced first.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = Advisory::query()
            ->active()
            ->with(['barangay:id,name', 'creator:id,name']);

        // Surface advisories for the user's own barangay first when known.
        if ($user !== null && $user->barangay_id !== null) {
            $query->orderByRaw('case when barangay_id = ? then 0 else 1 end', [$user->barangay_id]);
        }

        $query->orderByDesc('published_at')->orderByDesc('id');

        $advisories = $query
            ->get()
            ->map(fn (Advisory $advisory): array => $this->payload($advisory));

        return response()->json(['advisories' => $advisories]);
    }

    /**
     * A single advisory the app can still show.
     */
    public function show(string $advisory): JsonResponse
    {
        $advisory = Advisory::query()
            ->active()
            ->with(['barangay:id,name', 'creator:id,name'])
            ->findOrFail($advisory);

        return response()->json(['advisory' => $this->payload($advisory)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Advisory $advisory): array
    {
        return [
            'id' => $advisory->id,
            'title' => $advisory->title,
            'message' => $advisory->message,
            'severity' => $advisory->severity,
            'barangay_id' => $advisory->barangay_id,
            'barangay' => $advisory->barangay?->name,
            'barangay_name' => $advisory->barangay?->name,
            'published_at' => $advisory->published_at?->setTimezone(config('app.timezone', 'Asia/Manila'))->toIso8601String(),
            'expires_at' => $advisory->expires_at?->setTimezone(config('app.timezone', 'Asia/Manila'))->toIso8601String(),
            'is_active' => (bool) $advisory->is_active,
            'created_by' => $advisory->created_by,
        ];
    }
}
