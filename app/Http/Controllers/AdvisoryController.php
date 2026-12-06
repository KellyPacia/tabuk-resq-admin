<?php

namespace App\Http\Controllers;

use App\Models\Advisory;
use App\Models\Barangay;
use App\Support\Push\AdvisoryNotifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdvisoryController extends Controller
{
    /**
     * Advisories currently live in the mobile app.
     */
    public function index(): Response
    {
        return Inertia::render('advisories/index', [
            'advisories' => $this->rows(Advisory::query()->active()),
            'barangays' => Barangay::query()->orderBy('name')->get(['id', 'name']),
            'severities' => Advisory::SEVERITIES,
            'stats' => [
                'active' => Advisory::query()->active()->count(),
                'critical' => Advisory::query()
                    ->active()
                    ->where('severity', Advisory::SEVERITY_CRITICAL)
                    ->count(),
                'archived' => Advisory::query()->archived()->count(),
            ],
        ]);
    }

    /**
     * Advisories that expired or were archived by an administrator.
     */
    public function archived(): Response
    {
        return Inertia::render('advisories/archived', [
            'advisories' => $this->rows(Advisory::query()->archived()),
        ]);
    }

    /**
     * Publish a new advisory and push it to the mobile app.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:2000'],
            'severity' => ['required', 'string', Rule::in(Advisory::SEVERITIES)],
            'barangay_id' => ['nullable', 'integer', 'exists:barangays,id'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        $advisory = Advisory::query()->create([
            ...$validated,
            'published_at' => now(),
            'is_active' => true,
            'created_by' => $request->user()->id,
        ]);

        AdvisoryNotifier::published($advisory);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Advisory published and pushed to the mobile app.'),
        ]);

        return back();
    }

    /**
     * Take an advisory out of the app before it expires.
     */
    public function archive(Request $request): RedirectResponse
    {
        $advisory = Advisory::query()->findOrFail($request->route('advisory'));

        $advisory->update(['is_active' => false]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Advisory archived.'),
        ]);

        return back();
    }

    /**
     * @param  Builder<Advisory>  $query
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(Builder $query): Collection
    {
        return $query
            ->with(['barangay:id,name', 'creator:id,name'])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Advisory $advisory): array => [
                'id' => $advisory->id,
                'title' => $advisory->title,
                'message' => $advisory->message,
                'severity' => $advisory->severity,
                'barangay' => $advisory->barangay?->name,
                'publishedAt' => $advisory->published_at?->toIso8601String(),
                'expiresAt' => $advisory->expires_at?->toIso8601String(),
                'isActive' => (bool) $advisory->is_active,
                'createdBy' => $advisory->creator?->name,
            ]);
    }
}
