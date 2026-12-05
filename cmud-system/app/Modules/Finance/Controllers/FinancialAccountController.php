<?php

namespace App\Modules\Finance\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Finance\FinancialAccount;
use App\Modules\Finance\Requests\FinancialAccount\StoreFinancialAccountRequest;
use App\Modules\Finance\Requests\FinancialAccount\UpdateFinancialAccountRequest;
use App\Modules\Finance\Services\FinancialAccount\FinancialAccountService;
use Illuminate\Http\JsonResponse;

/** HTTP endpoints for institute financial-account details only. */
class FinancialAccountController extends Controller
{
    public function index(FinancialAccountService $accounts): JsonResponse
    {
        return response()->json(['data' => $accounts->list()]);
    }

    public function store(StoreFinancialAccountRequest $request, FinancialAccountService $accounts): JsonResponse
    {
        return response()->json([
            'message' => 'Account information saved.',
            'data' => $accounts->create($request->validated())->load('branch:id,name'),
        ], 201);
    }

    public function update(UpdateFinancialAccountRequest $request, FinancialAccount $financialAccount, FinancialAccountService $accounts): JsonResponse
    {
        return response()->json([
            'message' => 'Account information updated.',
            'data' => $accounts->update($financialAccount, $request->validated()),
        ]);
    }

    public function destroy(FinancialAccount $financialAccount, FinancialAccountService $accounts): JsonResponse
    {
        $accounts->delete($financialAccount);

        return response()->json(['message' => 'Account information deleted.']);
    }
}
