<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApprovedResponder
{
    /**
     * Restrict an API route to responders an administrator has approved.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(
            $request->user()?->isApprovedResponder(),
            403,
            __('This action is not available for your account.'),
        );

        return $next($request);
    }
}
