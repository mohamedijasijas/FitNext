<?php

namespace App\Http\Middleware;

use App\Models\GymMembership;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureGymRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $membership = $request->attributes->get('gym_membership');
        abort_unless($membership instanceof GymMembership && $membership->hasAnyRole($roles), 403, 'You do not have permission for this action.');

        return $next($request);
    }
}
