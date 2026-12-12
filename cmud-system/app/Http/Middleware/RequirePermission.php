<?php

namespace App\Http\Middleware;

use App\Models\Security\User;
use App\Support\Access\BranchAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Require an active account and its direct grant for a protected application action. */
class RequirePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->is_active, 403, 'An active account is required.');

        abort_if(
            BranchAccess::ids($user) === [],
            403,
            'Assign this account to at least one branch before accessing institute data.',
        );

        if (! $user->is_super_admin) {
            abort_unless(
                $user->permissions()->where('guard_name', 'web')->whereIn('name', explode('|', $permission))->exists(),
                403,
                'You do not have permission to perform this action.',
            );
        }

        return $next($request);
    }
}
