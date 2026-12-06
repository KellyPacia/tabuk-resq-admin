<?php

namespace App\Http\Controllers;

use App\Models\Incident;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ResponderController extends Controller
{
    /**
     * Show the responder table with each account's incident activity.
     */
    public function index(Request $request): Response
    {
        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'role' => (string) $request->query('role', ''),
        ];

        $reportsFiled = Incident::query()
            ->whereNotNull('reporter_id')
            ->groupBy('reporter_id')
            ->selectRaw('reporter_id, count(*) as total')
            ->pluck('total', 'reporter_id');

        $verified = Incident::query()
            ->whereNotNull('verified_by')
            ->groupBy('verified_by')
            ->selectRaw('verified_by, count(*) as total')
            ->pluck('total', 'verified_by');

        $crewAssignments = DB::table('pcr_crew')
            ->whereNotNull('user_id')
            ->groupBy('user_id')
            ->selectRaw('user_id, count(*) as total')
            ->pluck('total', 'user_id');

        $responders = User::query()
            ->with('barangay:id,name')
            ->whereIn('role', self::ROLES)
            ->where('responder_status', User::RESPONDER_STATUS_APPROVED)
            ->when($filters['search'] !== '', function ($query) use ($filters): void {
                $term = '%'.Str::lower($filters['search']).'%';

                $query->where(function ($query) use ($term): void {
                    $query->whereRaw('LOWER(name) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(phone) LIKE ?', [$term]);
                });
            })
            ->when(
                in_array($filters['role'], self::ROLES, true),
                fn ($query) => $query->where('role', $filters['role']),
            )
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role,
                'barangay' => $user->barangay?->name,
                'isActive' => (bool) $user->is_active,
                'dutyStatus' => $user->duty_status,
                'reportsFiled' => (int) ($reportsFiled[$user->id] ?? 0),
                'verified' => (int) ($verified[$user->id] ?? 0),
                'crewAssignments' => (int) ($crewAssignments[$user->id] ?? 0),
            ]);

        return Inertia::render('responders/index', [
            'responders' => $responders,
            'filters' => $filters,
            'roles' => self::ROLES,
            'stats' => [
                'total' => User::query()->whereIn('role', self::ROLES)->where('responder_status', User::RESPONDER_STATUS_APPROVED)->count(),
                'active' => User::query()->whereIn('role', self::ROLES)->where('responder_status', User::RESPONDER_STATUS_APPROVED)->where('is_active', true)->count(),
                'crewAssignments' => (int) DB::table('pcr_crew')->whereNotNull('user_id')->count(),
            ],
        ]);
    }

    /**
     * Roles that make up the responder team. Administrators are excluded.
     *
     * @var list<string>
     */
    private const ROLES = User::RESPONDER_ROLES;
}
