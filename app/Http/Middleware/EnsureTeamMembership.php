<?php

namespace App\Http\Middleware;

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureTeamMembership
{
    public function handle(Request $request, Closure $next, ?string $minimumRole = null): Response
    {
        [$user, $team] = [$request->user(), $this->team($request)];

        if (! $user) {
            abort(403);
        }

        if (! $team || ! $user->belongsToTeam($team)) {
            $ownTeam = $user->currentTeam ?? $user->personalTeam();

            abort_if(! $ownTeam, 403);

            Inertia::flash('toast', [
                'type' => 'info',
                'message' => 'That team link is not yours, so we opened your own.',
            ]);

            URL::defaults([
                'current_team' => $ownTeam->slug,
                'team' => $ownTeam->slug,
            ]);

            $route = $request->route();
            $name = $route?->getName();
            $parameters = $route?->parameters() ?? [];

            foreach (['current_team', 'team'] as $parameter) {
                if (array_key_exists($parameter, $parameters)) {
                    $parameters[$parameter] = $ownTeam->slug;
                }
            }

            $response = $name
                ? redirect()->route($name, $parameters)
                : redirect("/{$ownTeam->slug}/dashboard");

            if ($query = $request->getQueryString()) {
                $response->setTargetUrl($response->getTargetUrl().'?'.$query);
            }

            return $response;
        }

        $this->ensureTeamMemberHasRequiredRole($user, $team, $minimumRole);

        if ($request->route('current_team') && ! $user->isCurrentTeam($team)) {
            $user->switchTeam($team);
        }

        return $next($request);
    }

    protected function ensureTeamMemberHasRequiredRole(User $user, Team $team, ?string $minimumRole): void
    {
        if ($minimumRole === null) {
            return;
        }

        $role = $user->teamRole($team);

        $requiredRole = TeamRole::tryFrom($minimumRole);

        if ($requiredRole === null || $role === null || ! $role->isAtLeast($requiredRole)) {
            abort(403);
        }
    }

    protected function team(Request $request): ?Team
    {
        $team = $request->route('current_team') ?? $request->route('team');

        if (is_string($team)) {
            $team = Team::where('slug', $team)->first();
        }

        return $team;
    }
}
