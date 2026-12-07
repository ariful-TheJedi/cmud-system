<?php

namespace App\Http\Middleware;

use App\Models\Security\User;
use App\Modules\UserAccessControl\Services\UserAccessControl\UserPageAccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Restrict a page route to users granted every opening permission in its catalog entry. */
class RequirePageAccess
{
    public function handle(Request $request, Closure $next, string $module, string $page): Response
    {
        $user = $request->user();

        abort_unless(
            $user instanceof User && app(UserPageAccessService::class)->canOpen($user, $module, $page),
            403,
            'You do not have access to this page.',
        );

        return $next($request);
    }
}
