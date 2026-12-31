<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/** Explain pending foundation migrations instead of returning an SQL error to administrators. */
class RequireUserAccessSchema
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Schema::hasTable('user_permissions') && Schema::hasTable('user_branches') && Schema::hasColumn('users', 'branch_access_mode'), 503, 'User access setup is incomplete. Apply the pending user-access migrations before using this module.');

        return $next($request);
    }
}
