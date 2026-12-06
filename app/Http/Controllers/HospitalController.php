<?php

namespace App\Http\Controllers;

use App\Models\Hospital;
use App\Support\TabukBoundary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class HospitalController extends Controller
{
    /**
     * Status filters the hospital table understands.
     *
     * @var list<string>
     */
    private const STATUSES = ['active', 'inactive', 'unverified'];

    /**
     * Show the hospital directory responders pick a destination from.
     */
    public function index(Request $request): Response
    {
        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'status' => (string) $request->query('status', ''),
        ];

        $hospitals = Hospital::query()
            ->when($filters['search'] !== '', function ($query) use ($filters): void {
                $term = '%'.Str::lower($filters['search']).'%';

                $query->where(function ($query) use ($term): void {
                    $query->whereRaw('LOWER(name) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(address) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(phone) LIKE ?', [$term]);
                });
            })
            ->when($filters['status'] === 'active', fn ($query) => $query->where('is_active', true))
            ->when($filters['status'] === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($filters['status'] === 'unverified', fn ($query) => $query->where('is_verified', false))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Hospital $hospital): array => [
                'id' => $hospital->id,
                'name' => $hospital->name,
                'address' => $hospital->address,
                'phone' => $hospital->phone,
                'latitude' => $hospital->latitude,
                'longitude' => $hospital->longitude,
                'isActive' => $hospital->is_active,
                'isVerified' => $hospital->is_verified,
                'source' => $hospital->source,
                'mapUrl' => $this->mapUrl($hospital),
                'isOutsideTabuk' => $hospital->latitude !== null
                    && $hospital->longitude !== null
                    && ! TabukBoundary::isInside(
                        (float) $hospital->latitude,
                        (float) $hospital->longitude,
                    ),
            ]);

        return Inertia::render('hospitals/index', [
            'hospitals' => $hospitals,
            'filters' => $filters,
            'statuses' => self::STATUSES,
            'map' => [
                'cityUrl' => 'https://www.openstreetmap.org/#map=12/17.4137/121.4440',
            ],
            'stats' => [
                'total' => Hospital::query()->count(),
                'active' => Hospital::query()->where('is_active', true)->count(),
                'verified' => Hospital::query()->where('is_verified', true)->count(),
                'imported' => Hospital::query()->where('source', Hospital::SOURCE_OSM)->count(),
            ],
        ]);
    }

    /**
     * Add a hospital by hand; it is trusted for dispatch straight away.
     */
    public function store(Request $request): RedirectResponse
    {
        Hospital::query()->create($this->validated($request) + [
            'is_active' => true,
            'is_verified' => true,
            'source' => Hospital::SOURCE_MANUAL,
        ]);

        return back()->with('success', __('Hospital added.'));
    }

    public function update(Request $request): RedirectResponse
    {
        $hospital = $this->hospital($request);

        $hospital->update($this->validated($request));

        return back()->with('success', __('Hospital updated.'));
    }

    /**
     * Take a hospital out of (or put it back into) dispatch.
     */
    public function toggleActive(Request $request): RedirectResponse
    {
        $hospital = $this->hospital($request);

        $hospital->update(['is_active' => ! $hospital->is_active]);

        return back()->with('success', $hospital->is_active
            ? __('Hospital is active again.')
            : __('Hospital removed from dispatch.'));
    }

    /**
     * Mark an imported hospital as checked against the ground truth.
     */
    public function verify(Request $request): RedirectResponse
    {
        $hospital = $this->hospital($request);

        $hospital->update(['is_verified' => true, 'is_active' => true]);

        return back()->with('success', __('Hospital verified.'));
    }

    /**
     * Remove a hospital that is no longer needed.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $hospital = $this->hospital($request);

        if ($hospital->incidents()->exists()) {
            return back()->with('error', __('This hospital is referenced by an incident and cannot be deleted.'));
        }

        $hospital->delete();

        return back()->with('success', __('Hospital deleted.'));
    }

    /**
     * The hospital bound to the route.
     */
    private function hospital(Request $request): Hospital
    {
        return Hospital::query()->findOrFail($request->route('hospital'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $latitude = $validated['latitude'] ?? null;
        $longitude = $validated['longitude'] ?? null;

        if ($latitude !== null && $longitude !== null
            && ! TabukBoundary::isInside((float) $latitude, (float) $longitude)) {
            throw ValidationException::withMessages([
                'latitude' => __('This location is outside Tabuk City, Kalinga.'),
                'longitude' => __('This location is outside Tabuk City, Kalinga.'),
            ]);
        }

        return $validated;
    }

    /**
     * OpenStreetMap link for a hospital: its pin when known, otherwise a search.
     */
    private function mapUrl(Hospital $hospital): string
    {
        if ($hospital->latitude !== null && $hospital->longitude !== null) {
            return 'https://www.openstreetmap.org/?mlat='.$hospital->latitude
                .'&mlon='.$hospital->longitude.'#map=17/'.$hospital->latitude.'/'.$hospital->longitude;
        }

        return 'https://www.openstreetmap.org/search?query='.rawurlencode($hospital->name.', Tabuk City, Kalinga');
    }
}
