<?php

namespace App\Modules\Finance\MobileBanking\Bkash;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** Translate bKash verification requests and service results into API responses. */
class BkashPaymentController extends Controller
{
    public function verify(BkashPaymentRequest $request, BkashPaymentService $bkash): JsonResponse
    {
        $result = $bkash->verifyTransaction(
            $request->validated('trx_id'),
            (string) $request->validated('amount'),
        );

        return response()->json(['data' => $result]);
    }
}
