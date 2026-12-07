<?php

namespace App\Modules\UserAccessControl\Controllers\UserAccessControl;

use App\Http\Controllers\Controller;
use App\Models\Security\User;
use App\Modules\UserAccessControl\Requests\UserAccessControl\CreateUserFromStuffRequest;
use App\Modules\UserAccessControl\Requests\UserAccessControl\CreateUserRequest;
use App\Modules\UserAccessControl\Requests\UserAccessControl\ListUsersRequest;
use App\Modules\UserAccessControl\Services\UserAccessControl\UserAccessService;
use App\Modules\UserAccessControl\Services\UserAccessControl\UserManagementService;
use Illuminate\Http\JsonResponse;

class UserManagementController extends Controller
{
    public function index(ListUsersRequest $request, UserAccessService $access): JsonResponse
    {
        return response()->json($access->directory($request->validated()));
    }

    public function eligibleEmployees(UserManagementService $users): JsonResponse
    {
        return response()->json(['data' => $users->eligibleEmployees()]);
    }

    public function store(CreateUserRequest $request, UserManagementService $users, UserAccessService $access): JsonResponse
    {
        $user = $users->createStandalone($request->user(), $request->validated(), ['ip_address' => $request->ip(), 'user_agent' => $request->userAgent()]);

        return $this->created($user, $access);
    }

    public function storeFromEmployee(CreateUserFromStuffRequest $request, UserManagementService $users, UserAccessService $access): JsonResponse
    {
        $user = $users->createFromEmployee(
            $request->user(),
            (int) $request->validated('stuff_id'),
            $request->validated('password'),
            ['ip_address' => $request->ip(), 'user_agent' => $request->userAgent()],
        );

        return $this->created($user, $access);
    }

    private function created(User $user, UserAccessService $access): JsonResponse
    {
        return response()->json([
            'data' => $access->details($user),
            'message' => 'Account created with an assigned password and no access grants.',
        ], 201);
    }
}
