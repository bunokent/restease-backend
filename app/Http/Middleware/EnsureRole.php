<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        // Check active_role or default role from roles relationship (pivot `default` column)
        $activeRole = $user->active_role ?? null;

        if (! $activeRole && method_exists($user, 'roles')) {
            $defaultRole = $user->roles()->wherePivot('default', true)->first();
            if ($defaultRole) {
                $activeRole = $defaultRole->name;
            } else {
                $activeRole = $user->roles()->first()?->name;
            }
        }

        if (! in_array($activeRole, $roles)) {
            return response()->json(['message' => 'Unauthorized role access.'], 403);
        }

        return $next($request);
    }
}
