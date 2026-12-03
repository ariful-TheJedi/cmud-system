<?php

namespace App\Modules\Institute\Inventory\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Institute\Asset;
use App\Models\Institute\Stock;
use App\Modules\Institute\Inventory\Requests\StoreAssetMovementRequest;
use App\Modules\Institute\Inventory\Requests\StoreAssetRequest;
use App\Modules\Institute\Inventory\Requests\StoreStockMovementRequest;
use App\Modules\Institute\Inventory\Requests\StoreStockRequest;
use App\Modules\Institute\Inventory\Services\InventoryManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** HTTP adapter for inventory overview, stock actions, and asset history. */
class InventoryController extends Controller
{
    public function index(Request $request, InventoryManagementService $inventory): JsonResponse
    {
        return response()->json(['data' => $inventory->overview($request->query())]);
    }

    public function options(InventoryManagementService $inventory): JsonResponse
    {
        return response()->json(['data' => $inventory->options()]);
    }

    public function storeStock(StoreStockRequest $request, InventoryManagementService $inventory): JsonResponse
    {
        return response()->json(['message' => 'Stock item created.', 'data' => $inventory->createStock($request->validated(), $request->user())], Response::HTTP_CREATED);
    }

    public function moveStock(StoreStockMovementRequest $request, Stock $stock, InventoryManagementService $inventory): JsonResponse
    {
        return response()->json(['message' => 'Stock movement recorded.', 'data' => $inventory->moveStock($stock, $request->validated(), $request->user())], Response::HTTP_CREATED);
    }

    public function storeAsset(StoreAssetRequest $request, InventoryManagementService $inventory): JsonResponse
    {
        return response()->json(['message' => 'Asset registered.', 'data' => $inventory->createAsset($request->validated(), $request->user())], Response::HTTP_CREATED);
    }

    public function moveAsset(StoreAssetMovementRequest $request, Asset $asset, InventoryManagementService $inventory): JsonResponse
    {
        return response()->json(['message' => 'Asset movement recorded.', 'data' => $inventory->moveAsset($asset, $request->validated(), $request->user())], Response::HTTP_CREATED);
    }
}
