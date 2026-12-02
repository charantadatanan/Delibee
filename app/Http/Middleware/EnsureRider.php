<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the rider areas. Spatie exposes the check as hasRole(); isRole()
 * does not exist on the trait.
 */
class EnsureRider
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->hasRole('rider')) {
            abort(403, 'This area is for delivery riders.');
        }

        return $next($request);
    }
}
