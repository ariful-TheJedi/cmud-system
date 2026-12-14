<?php

namespace App\Modules\Finance\MobileBanking\Bkash;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** Serve bKash verification using the same service as student payment persistence. */
class BkashPaymentController extends Controller
{
    private BkashPaymentService $bkash;

    public function __construct()
    {
        $config = config('services.bkash');
        $baseUrl = rtrim((string) ($config['base_url'] ?? ''), '/');

        $this->bkash = new BkashPaymentService(
            appKey: (string) ($config['app_key'] ?? ''),
            appSecret: (string) ($config['app_secret'] ?? ''),
            username: (string) ($config['username'] ?? ''),
            password: (string) ($config['password'] ?? ''),
            tokenUrl: (string) ($config['token_url'] ?? ($baseUrl !== '' ? $baseUrl.'/tokenized/checkout/token/grant' : '')),
            transactionSearchUrl: (string) ($config['transaction_search_url'] ?? ($baseUrl !== '' ? $baseUrl.'/tokenized/checkout/general/searchTransaction' : '')),
            caBundle: $config['ca_bundle'],
            timeout: $config['timeout'],
            merchantAccount: isset($config['merchant_account']) ? (string) $config['merchant_account'] : null,
        );
    }

    public function verify(BkashPaymentRequest $request): JsonResponse
    {
        $data = $request->validated();
        $result = $this->bkash->verifyTransaction(
            $data['trx_id'],
            (string) $data['amount'],
            $data['payer_phone'],
        );

        return response()->json(['data' => $result]);
    }
}
