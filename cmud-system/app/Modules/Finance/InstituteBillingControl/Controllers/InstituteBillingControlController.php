<?php

namespace App\Modules\Finance\InstituteBillingControl\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Finance\InstituteExpenseCategory;
use App\Models\Finance\InstituteExpenseType;
use App\Modules\Finance\InstituteBillingControl\Requests\StoreInstituteBillingCategoryRequest;
use App\Modules\Finance\InstituteBillingControl\Requests\StoreInstituteBillingItemRequest;
use App\Modules\Finance\InstituteBillingControl\Requests\StoreInstituteBillingPriceRequest;
use App\Modules\Finance\InstituteBillingControl\Services\InstituteBillingControlService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** HTTP adapter for institute billing category, item, and price-version controls. */
class InstituteBillingControlController extends Controller
{
    public function index(Request $request, InstituteBillingControlService $control): JsonResponse
    {
        $data = $control->index($request->query('search'), $request->query());
        $user = $request->user();
        $keys = [
            'finance.institute_billing_control.view',
            'finance.institute_billing_categories.create',
            'finance.institute_billing_items.create',
            'finance.institute_billing_prices.create_version',
        ];
        $granted = $user->is_super_admin
            ? $keys
            : $user->permissions()->where('guard_name', 'web')->whereIn('name', $keys)->pluck('name')->all();
        $data['user_access'] = array_replace(array_fill_keys($keys, false), array_fill_keys($granted, true));

        return response()->json(['data' => $data]);
    }

    public function storeCategory(StoreInstituteBillingCategoryRequest $request, InstituteBillingControlService $control): JsonResponse
    {
        return response()->json(['message' => 'Billing category created.', 'data' => $control->createCategory($request->validated())], Response::HTTP_CREATED);
    }

    public function storeItem(StoreInstituteBillingItemRequest $request, InstituteExpenseType $category, InstituteBillingControlService $control): JsonResponse
    {
        return response()->json(['message' => 'Billing item created.', 'data' => $control->createItem($category, $request->validated(), (int) $request->user()->id)], Response::HTTP_CREATED);
    }

    public function storePrice(StoreInstituteBillingPriceRequest $request, InstituteExpenseCategory $item, InstituteBillingControlService $control): JsonResponse
    {
        return response()->json(['message' => 'Price version recorded.', 'data' => $control->createPriceVersion($item, $request->validated(), (int) $request->user()->id)], Response::HTTP_CREATED);
    }
}
