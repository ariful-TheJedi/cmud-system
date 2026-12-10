<?php

use App\Modules\Finance\MobileBanking\Bkash\BkashPaymentService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    Cache::flush();
    Config::set('services.bkash', [
        'base_url' => 'https://tokenized.sandbox.bka.sh/v1.2.0-beta',
        'app_key' => 'test-app-key',
        'app_secret' => 'test-app-secret',
        'username' => 'test-username',
        'password' => 'test-password',
    ]);
});

it('verifies a completed bKash transaction when its ID and amount match', function (): void {
    Http::fake([
        '*/checkout/token/grant' => Http::response(['id_token' => 'sandbox-token', 'expires_in' => 3600]),
        '*/checkout/payment/search/TRX123ABC' => Http::response([
            'trxID' => 'TRX123ABC',
            'amount' => '1250.00',
            'currency' => 'BDT',
            'transactionStatus' => 'Completed',
            'completedTime' => '2026-12-10T12:00:00 GMT+0600',
            'customerMsisdn' => '01700000000',
        ]),
    ]);

    $result = app(BkashPaymentService::class)->verifyTransaction('TRX123ABC', '1250.00');

    expect($result['verified'])->toBeTrue()
        ->and($result['valid'])->toBeTrue()
        ->and($result['verification']['amount_matches'])->toBeTrue()
        ->and($result['verification']['customer_phone'])->toBe('01700000000');

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/checkout/payment/search/TRX123ABC')
        && $request->hasHeader('X-App-Key', 'test-app-key')
        && $request->hasHeader('Authorization', 'Bearer sandbox-token'));
});

it('does not verify a transaction when the amount differs', function (): void {
    Http::fake([
        '*/checkout/token/grant' => Http::response(['id_token' => 'sandbox-token', 'expires_in' => 3600]),
        '*/checkout/payment/search/TRX123ABC' => Http::response([
            'trxID' => 'TRX123ABC',
            'amount' => '1249.99',
            'currency' => 'BDT',
            'transactionStatus' => 'Completed',
        ]),
    ]);

    $result = app(BkashPaymentService::class)->verifyTransaction('TRX123ABC', '1250.00');

    expect($result['verified'])->toBeFalse()
        ->and($result['reason'])->toBe('amount_mismatch')
        ->and($result['verification']['amount_matches'])->toBeFalse();
});

it('does not verify transactions that are not completed or use another currency', function (): void {
    Http::fake([
        '*/checkout/token/grant' => Http::response(['id_token' => 'sandbox-token', 'expires_in' => 3600]),
        '*/checkout/payment/search/TRX123ABC' => Http::response([
            'trxID' => 'TRX123ABC',
            'amount' => '1250.00',
            'currency' => 'USD',
            'transactionStatus' => 'Initiated',
        ]),
    ]);

    $result = app(BkashPaymentService::class)->verifyTransaction('TRX123ABC', '1250.00');

    expect($result['verified'])->toBeFalse()
        ->and($result['verification']['currency_matches'])->toBeFalse()
        ->and($result['verification']['is_completed'])->toBeFalse();
});

it('returns a clear invalid-transaction result when bKash does not recognize the transaction ID', function (): void {
    Http::fake([
        '*/checkout/token/grant' => Http::response(['id_token' => 'sandbox-token', 'expires_in' => 3600]),
        '*/checkout/payment/search/BADTRX' => Http::response([
            'statusCode' => '2029',
            'statusMessage' => 'Transaction not found',
        ]),
    ]);

    $result = app(BkashPaymentService::class)->verifyTransaction('BADTRX', '1250.00');

    expect($result['valid'])->toBeFalse()
        ->and($result['verified'])->toBeFalse()
        ->and($result['reason'])->toBe('invalid_transaction')
        ->and($result['verification']['provider_message'])->toBe('Transaction not found');
});
