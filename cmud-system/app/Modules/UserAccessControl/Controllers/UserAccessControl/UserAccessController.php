<?php

namespace App\Modules\UserAccessControl\Controllers\UserAccessControl;

use App\Http\Controllers\Controller;
use App\Models\Security\User;
use App\Modules\UserAccessControl\Requests\UserAccessControl\UpdateUserAccessRequest;
use App\Modules\UserAccessControl\Requests\UserAccessControl\ResetUserPasswordRequest;
use App\Modules\UserAccessControl\Services\UserAccessControl\AccessCatalogService;
use App\Modules\UserAccessControl\Services\UserAccessControl\UserAccessService;
use App\Modules\UserAccessControl\Services\UserAccessControl\UserManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserAccessController extends Controller
{
    public function catalog(AccessCatalogService $catalog): JsonResponse
    {
        return response()->json(['data' => $catalog->catalog()]);
    }

    public function branches(AccessCatalogService $catalog): JsonResponse
    {
        return response()->json(['data' => $catalog->catalog()['branches']]);
    }

    public function show(User $user, UserAccessService $access): JsonResponse
    {
        $access->assertTarget($user);

        return response()->json(['data' => $access->details($user)]);
    }

    public function update(UpdateUserAccessRequest $request, User $user, UserAccessService $access): JsonResponse
    {
        return response()->json(['data' => $access->update($request->user(), $user, $request->validated(), ['ip_address' => $request->ip(), 'user_agent' => $request->userAgent()]), 'message' => 'User access saved.']);
    }

    public function resetPassword(ResetUserPasswordRequest $request, User $user, UserManagementService $users): JsonResponse
    {
        $users->resetPassword($request->user(), $user, $request->validated('password'), ['ip_address' => $request->ip(), 'user_agent' => $request->userAgent()]);

        return response()->json(['message' => 'A new password has been assigned.']);
    }

    public function history(Request $request, User $user, UserAccessService $access): JsonResponse
    {
        $access->assertTarget($user);
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return response()->json($access->history($user, (int) ($data['per_page'] ?? 15)));
    }
}
