<?php

namespace App\Modules\Finance\Controllers\InstituteBill;

use App\Http\Controllers\Controller;
use App\Models\Finance\InstituteExpense;
use App\Models\Security\User;
use App\Modules\Finance\Requests\InstituteBill\InstituteBillItemSearchRequest;
use App\Modules\Finance\Requests\InstituteBill\InstituteBillIndexRequest;
use App\Modules\Finance\Requests\InstituteBill\InstituteBillStoreRequest;
use App\Modules\Finance\Requests\InstituteBill\InstituteBillCashPaymentRequest;
use App\Modules\Finance\Requests\InstituteBill\InstituteBillStatusUpdateRequest;
use App\Modules\Finance\Services\InstituteBill\InstituteBillNumberPolicy;
use App\Modules\Finance\Services\InstituteBill\InstituteBillService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** HTTP adapter for Institute Billing register, details, and creation. */
class InstituteBillController extends Controller
{
    public function index(InstituteBillIndexRequest $request, InstituteBillService $service): JsonResponse
    {
        $user = $request->user();
        $result = $service->list($request->validated(), $user);
        $userAccess = $this->userAccess($user);

        return response()->json([
            'data' => array_map(fn (InstituteExpense $bill): array => $service->show($bill, $user), $result['bills']->items()),
            'meta' => [
                'current_page' => $result['bills']->currentPage(),
                'last_page' => $result['bills']->lastPage(),
                'per_page' => $result['bills']->perPage(),
                'total' => $result['bills']->total(),
            ],
            'user_access' => $userAccess,
            'options' => $userAccess['finance.institute_bills.create']
                ? $service->formOptions($user)
                : null,
        ]);
    }

    public function options(Request $request, InstituteBillService $service): JsonResponse
    {
        return response()->json(['data' => $service->formOptions($request->user())]);
    }

    public function billingItems(InstituteBillItemSearchRequest $request, InstituteBillService $service): JsonResponse
    {
        return response()->json([
            'data' => $service->searchBillingItems((string) ($request->validated()['search'] ?? ''), $request->user()),
        ]);
    }

    public function show(Request $request, InstituteExpense $bill, InstituteBillService $service): JsonResponse
    {
        return response()->json(['data' => $service->show($bill, $request->user())]);
    }

    public function store(
        InstituteBillStoreRequest $request,
        InstituteBillService $service,
        InstituteBillNumberPolicy $numberPolicy,
    ): JsonResponse {
        $data = $request->validated();
        if (isset($data['cash_payment'])) {
            abort_unless($this->userAccess($request->user())['finance.institute_bill_payments.create'], 403);
        }

        return response()->json([
            'message' => 'Institute bill created successfully.',
            'data' => $service->create(
                $data,
                $request->user(),
                $numberPolicy,
            ),
        ], 201);
    }

    /** Apply an approval-state change and return the refreshed bill record. */
    public function updateStatus(
        InstituteBillStatusUpdateRequest $request,
        InstituteExpense $bill,
        InstituteBillService $service,
    ): JsonResponse {
        return response()->json([
            'message' => 'Institute bill status updated successfully.',
            'data' => $service->updateStatus(
                $bill,
                $request->validated(),
                $request->user(),
            ),
        ]);
    }

    /** Record a cash payment after the bill has been approved. */
    public function storeCashPayment(
        InstituteBillCashPaymentRequest $request,
        InstituteExpense $bill,
        InstituteBillService $service,
    ): JsonResponse {
        return response()->json([
            'message' => 'Cash payment recorded successfully.',
            'data' => $service->recordCashPayment(
                $bill,
                $request->validated(),
                $request->user(),
            ),
        ], 201);
    }

    /** Include the signed-in user's action grants with the paginated page dataset. */
    private function userAccess(User $user): array
    {
        $keys = [
            'finance.institute_bills.view',
            'finance.institute_bills.create',
            'finance.institute_bills.update_status',
            'finance.institute_bill_payments.create',
        ];
        $granted = $user->is_super_admin
            ? $keys
            : $user->permissions()->where('guard_name', 'web')->whereIn('name', $keys)->pluck('name')->all();

        return array_replace(array_fill_keys($keys, false), array_fill_keys($granted, true));
    }
}
