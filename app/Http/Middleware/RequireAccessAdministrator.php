<?php

namespace App\Http\Middleware;

use App\Models\Security\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Limit access administration without granting a blanket bypass to other policies. */
class RequireAccessAdministrator
{
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $actor->is_active && $actor->is_super_admin, 403, 'Only an active super admin can manage user access.');

        return $next($request);
    }
}
