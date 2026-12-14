<?php

use App\Modules\Finance\MobileBanking\Bkash\BkashPaymentService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    Cache::flush();
    Config::set('services.bkash', [
        'token_url' => 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout/token/grant',
        'transaction_search_url' => 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout/general/searchTransaction',
        'app_key' => 'test-app-key',
        'app_secret' => 'test-app-secret',
        'username' => 'test-username',
        'password' => 'test-password',
    ]);
});

it('selects bKash credentials strictly from the application environment', function (string $appEnv, string $selected): void {
    $environment = ['APP_ENV' => $appEnv, 'BKASH_CA_BUNDLE' => ''];
    foreach (['SANDBOX', 'PRODUCTION'] as $mode) {
        foreach (['BASE_URL', 'USERNAME', 'PASSWORD', 'APP_KEY', 'APP_SECRET'] as $suffix) {
            $environment['BKASH_'.$mode.'_'.$suffix] = $mode.'_'.$suffix;
        }
    }
    // Load config in isolation so the test neither alters this process's environment
    // nor loads any real merchant credentials from the developer's .env file.
    $process = new Process([PHP_BINARY, '-r', <<<'PHP'
require getcwd().'/vendor/autoload.php';
$config = require getcwd().'/config/services.php';
echo json_encode($config['bkash']);
PHP], base_path(), $environment);
    $process->mustRun();
    $config = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
    expect($config['env'])->toBe($selected);
    foreach (['base_url', 'username', 'password', 'app_key', 'app_secret'] as $key) {
        expect($config[$key])->toBe(strtoupper($selected.'_'.$key));
    }
})->with(['local' => ['local', 'sandbox'], 'testing' => ['testing', 'sandbox'], 'staging' => ['staging', 'sandbox'], 'production' => ['production', 'production']]);

it('builds verification endpoints from the selected base URL', function (): void {
    Config::set('services.bkash.base_url', 'https://example.test/v1.2.0-beta/');
    Config::set('services.bkash.token_url', null);
    Config::set('services.bkash.transaction_search_url', null);
    Http::fake([
        'https://example.test/v1.2.0-beta/tokenized/checkout/token/grant' => Http::response(['id_token' => 'test-token']),
        'https://example.test/v1.2.0-beta/tokenized/checkout/general/searchTransaction' => Http::response(['statusCode' => '2033', 'statusMessage' => 'Transaction Not Found']),
    ]);

    app(BkashPaymentService::class)->searchTransaction('TRX123ABC');
    Http::assertSentCount(2);
});

it('checks every verification condition using exact decimal amounts', function (array $overrides, string $amount, ?string $reason): void {
    $result = app(BkashPaymentService::class)->validateTransaction(array_merge([
        'statusCode' => '0000', 'trxID' => 'TRX123ABC', 'amount' => '0.10',
        'currency' => 'BDT', 'transactionStatus' => 'Completed', 'customerMsisdn' => '01700000000',
    ], $overrides), $amount, ' trx123abc ', '01700000000');

    expect($result['verified'])->toBe($reason === null)
        ->and($result['reason'])->toBe($reason);
})->with([
    'equivalent decimal amounts' => [[], '0.1', null],
    'one paisa mismatch' => [[], '0.11', 'amount_mismatch'],
    'wrong id' => [['trxID' => 'OTHER'], '0.10', 'transaction_id_mismatch'],
    'missing id' => [['trxID' => null], '0.10', 'transaction_not_found'],
    'wrong currency' => [['currency' => 'USD'], '0.10', 'currency_mismatch'],
    'incomplete' => [['transactionStatus' => 'Initiated'], '0.10', 'transaction_not_completed'],
    'missing amount' => [['amount' => null], '0.10', 'invalid_transaction_amount'],
    'malformed amount' => [['amount' => []], '0.10', 'invalid_transaction_amount'],
    'zero expected' => [[], '0', 'invalid_expected_amount'],
    'scientific notation' => [[], '1e2', 'invalid_expected_amount'],
    'excess precision' => [[], '0.100', 'invalid_expected_amount'],
    'maximum decimal' => [['amount' => '9999999999.99'], '9999999999.99', null],
    'payer mismatch' => [['customerMsisdn' => '01800000000'], '0.10', 'payer_phone_mismatch'],
    'missing payer' => [['customerMsisdn' => null], '0.10', 'payer_phone_unavailable'],
]);

it('maps upstream failures to safe HTTP errors', function (string $failure, int $status): void {
    Http::fake([
        '*/token/grant' => Http::response(['id_token' => 'test-token']),
        '*/searchTransaction' => match ($failure) {
            'connection' => Http::failedConnection(),
            'http' => Http::response(['internal' => 'sensitive upstream detail'], 500),
            default => Http::response('invalid json', 200),
        },
    ]);

    try {
        app(BkashPaymentService::class)->verifyTransaction('TRX123ABC', '100.00', '01700000000');
        $this->fail('Expected an upstream exception.');
    } catch (HttpException $exception) {
        expect($exception->getStatusCode())->toBe($status)
            ->and($exception->getMessage())->not->toContain('sensitive upstream detail');
    }
})->with(['connection' => ['connection', 503], 'http' => ['http', 502], 'invalid json' => ['json', 502]]);

it('uses configured endpoint overrides and normalizes lookup IDs', function (): void {
    Config::set('services.bkash.token_url', 'https://example.test/token');
    Config::set('services.bkash.transaction_search_url', 'https://example.test/search');
    Http::fake([
        'https://example.test/token' => Http::response(['id_token' => 'test-token']),
        'https://example.test/search' => Http::response(['statusCode' => '2033', 'statusMessage' => 'Transaction Not Found']),
    ]);

    app(BkashPaymentService::class)->verifyTransaction(' trx123abc ', '100.00', '01700000000');
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://example.test/search' && $request['trxID'] === 'TRX123ABC');
});

it('returns a service unavailable error for missing configuration', function (): void {
    Config::set('services.bkash.app_key', '');
    Http::fake();
    try {
        app(BkashPaymentService::class)->verifyTransaction('TRX123ABC', '100.00', '01700000000');
        $this->fail('Expected a configuration exception.');
    } catch (ServiceUnavailableHttpException $exception) {
        expect($exception->getStatusCode())->toBe(503);
    }
    Http::assertNothingSent();
});

it('rejects invalid authentication without searching for the transaction', function (): void {
    Http::fake(['*/token/grant' => Http::response(['statusCode' => '2005', 'statusMessage' => 'Invalid credentials'])]);
    try {
        app(BkashPaymentService::class)->verifyTransaction('TRX123ABC', '100.00', '01700000000');
        $this->fail('Expected an authentication exception.');
    } catch (HttpException $exception) {
        expect($exception->getStatusCode())->toBe(502);
    }
    Http::assertSentCount(1);
});

it('verifies a completed bKash transaction when its ID and amount match', function (): void {
    Http::fake([
        '*/tokenized/checkout/token/grant' => Http::response(['id_token' => 'sandbox-token', 'expires_in' => 3600]),
        '*/tokenized/checkout/general/searchTransaction' => Http::response([
            'statusCode' => '0000', 'trxID' => 'TRX123ABC',
            'amount' => '1250.00',
            'currency' => 'BDT',
            'transactionStatus' => 'Completed',
            'completedTime' => '2026-12-10T12:00:00 GMT+0600',
            'customerMsisdn' => '01700000000',
        ]),
    ]);

    $result = app(BkashPaymentService::class)->verifyTransaction('TRX123ABC', '1250.00', '01700000000');

    expect($result['verified'])->toBeTrue()
        ->and($result['actual_amount'])->toBe('1250.00')
        ->and($result['customer_phone'])->toBe('01700000000');

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/tokenized/checkout/general/searchTransaction')
        && $request->method() === 'POST'
        && $request['trxID'] === 'TRX123ABC'
        && $request->hasHeader('X-App-Key', 'test-app-key')
        && $request->hasHeader('Authorization', 'sandbox-token'));
});

it('does not verify a transaction when the amount differs', function (): void {
    Http::fake([
        '*/tokenized/checkout/token/grant' => Http::response(['id_token' => 'sandbox-token', 'expires_in' => 3600]),
        '*/tokenized/checkout/general/searchTransaction' => Http::response([
            'statusCode' => '0000', 'trxID' => 'TRX123ABC',
            'amount' => '1249.99',
            'currency' => 'BDT',
            'transactionStatus' => 'Completed',
        ]),
    ]);

    $result = app(BkashPaymentService::class)->verifyTransaction('TRX123ABC', '1250.00', '01700000000');

    expect($result['verified'])->toBeFalse()
        ->and($result['reason'])->toBe('amount_mismatch')
        ->and($result['message'])->toContain('BDT 1250.00', 'BDT 1249.99');
});

it('does not verify transactions that are not completed or use another currency', function (): void {
    Http::fake([
        '*/tokenized/checkout/token/grant' => Http::response(['id_token' => 'sandbox-token', 'expires_in' => 3600]),
        '*/tokenized/checkout/general/searchTransaction' => Http::response([
            'statusCode' => '0000', 'trxID' => 'TRX123ABC',
            'amount' => '1250.00',
            'currency' => 'USD',
            'transactionStatus' => 'Initiated',
        ]),
    ]);

    $result = app(BkashPaymentService::class)->verifyTransaction('TRX123ABC', '1250.00', '01700000000');

    expect($result['verified'])->toBeFalse()
        ->and($result['reason'])->toBe('transaction_not_completed');
});

it('returns a clear invalid-transaction result when bKash does not recognize the transaction ID', function (): void {
    Http::fake([
        '*/tokenized/checkout/token/grant' => Http::response(['id_token' => 'sandbox-token', 'expires_in' => 3600]),
        '*/tokenized/checkout/general/searchTransaction' => Http::response([
            'statusCode' => '2029',
            'statusMessage' => 'Transaction not found',
        ]),
    ]);

    $result = app(BkashPaymentService::class)->verifyTransaction('BADTRX', '1250.00', '01700000000');

    expect($result['verified'])->toBeFalse()
        ->and($result['reason'])->toBe('provider_error')
        ->and($result['provider_message'])->toBe('Transaction not found');
});
