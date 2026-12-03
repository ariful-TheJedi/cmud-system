<?php

namespace App\Modules\Finance\InstituteBillingControl\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Finance\InstituteExpenseCategory;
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
        return response()->json(['data' => $control->index($request->query('search'))]);
    }

    public function storeCategory(StoreInstituteBillingCategoryRequest $request, InstituteBillingControlService $control): JsonResponse
    {
        return response()->json(['message' => 'Billing category created.', 'data' => $control->createCategory($request->validated())], Response::HTTP_CREATED);
    }

    public function storeItem(StoreInstituteBillingItemRequest $request, InstituteExpenseCategory $category, InstituteBillingControlService $control): JsonResponse
    {
        return response()->json(['message' => 'Billing item created.', 'data' => $control->createItem($category, $request->validated(), (int) $request->user()->id)], Response::HTTP_CREATED);
    }

    public function storePrice(StoreInstituteBillingPriceRequest $request, InstituteExpenseCategory $item, InstituteBillingControlService $control): JsonResponse
    {
        return response()->json(['message' => 'Price version recorded.', 'data' => $control->createPriceVersion($item, $request->validated(), (int) $request->user()->id)], Response::HTTP_CREATED);
    }
}
