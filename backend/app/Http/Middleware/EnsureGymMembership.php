<?php

namespace App\Http\Middleware;

use App\Models\Gym;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureGymMembership
{
    public function handle(Request $request, Closure $next): Response
    {
        $gym = $request->route('gym');
        abort_unless($gym instanceof Gym, 404);
        $membership = $request->user()->memberships()->where('gym_id', $gym->id)->where('status', 'active')->first();
        abort_unless($membership, 404, 'Gym not found.');
        abort_unless($gym->status === 'active', 403, 'This gym is inactive.');
        $request->attributes->set('gym_membership', $membership);

        return $next($request);
    }
}
