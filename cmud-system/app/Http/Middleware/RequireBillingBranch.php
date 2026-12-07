<?php

namespace App\Http\Middleware;

use Closure;
use App\Models\Security\User;
use App\Support\Access\BranchAccess;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Require branch assignment for billing workflows while preserving super-admin access. */
class RequireBillingBranch
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Billing needs a valid access-control assignment; the legacy users.branch_id is not authoritative.
        if ($user instanceof User && BranchAccess::ids($user) !== null && BranchAccess::ids($user) === []) {
            abort(403, 'A branch assignment is required to access billing.');
        }

        return $next($request);
    }
}
