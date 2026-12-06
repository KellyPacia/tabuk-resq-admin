<?php

namespace App\Http\Responses;

use App\Http\Responses\Concerns\RedirectsToCurrentTeam;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

class RegisterResponse implements RegisterResponseContract
{
    use RedirectsToCurrentTeam;

    /**
     * Send an auto-approved first administrator to their dashboard.
     *
     * Fortify signs every new registrant in. Anyone still waiting for approval
     * (or already declined) is signed straight back out and told why, so they
     * never hold a session.
     */
    public function toResponse($request): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->isAdminApproved()) {
            $message = $user->adminApprovalMessage();

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->wantsJson()) {
                return new JsonResponse(['message' => $message], 403);
            }

            return redirect()->route('login')->with('status', 'Your request was sent. An existing administrator must approve your account before you can log in.');
        }

        if ($request->wantsJson()) {
            return new JsonResponse(['two_factor' => false], 201);
        }

        return redirect()->intended(
            $this->redirectPathForCurrentTeam($request, Fortify::redirects('register'))
        );
    }
}
