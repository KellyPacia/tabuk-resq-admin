<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Hospital;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HospitalController extends Controller
{
    /**
     * Active hospitals, nearest first, for the responder choosing a destination.
     */
    public function nearest(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $latitude = (float) $validated['lat'];
        $longitude = (float) $validated['lng'];

        return response()->json(
            Hospital::nearestTo($latitude, $longitude)
                ->map(fn (Hospital $hospital): array => [
                    'id' => $hospital->id,
                    'name' => $hospital->name,
                    'address' => $hospital->address,
                    'phone' => $hospital->phone,
                    'latitude' => $hospital->latitude,
                    'longitude' => $hospital->longitude,
                    'distance_km' => $hospital->distance_km,
                    'is_verified' => $hospital->is_verified,
                    'source' => $hospital->source,
                ])
                ->values()
                ->all(),
        );
    }
}
