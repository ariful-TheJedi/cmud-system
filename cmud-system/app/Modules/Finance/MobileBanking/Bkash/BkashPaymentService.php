<?php

namespace App\Modules\Finance\MobileBanking\Bkash;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

class BkashPaymentService
{
    private ?string $token = null;

    public function __construct(
        private string $appKey,
        private string $appSecret,
        private string $username,
        private string $password,
        private string $tokenUrl,
        private string $transactionSearchUrl,
        private string|bool $caBundle = true,
        private int $timeout = 30,
    ) {}

    /**
     * Authenticate with bKash and get access token.
     */
    private function getToken(): string
    {
        if ($this->token) {
            return $this->token;
        }

        foreach ([$this->appKey, $this->appSecret, $this->username, $this->password] as $value) {
            if (trim($value) === '') {
                throw new ServiceUnavailableHttpException(null, 'bKash verification is not configured.');
            }
        }

        if (trim($this->tokenUrl) === '' || trim($this->transactionSearchUrl) === '') {
            throw new ServiceUnavailableHttpException(null, 'bKash verification endpoints are not configured.');
        }

        $response = $this->post(
            $this->http()->withHeaders([
                'username' => $this->username,
                'password' => $this->password,
            ]),
            $this->tokenUrl,
            ['app_key' => $this->appKey, 'app_secret' => $this->appSecret],
        );

        if (! is_string($response['id_token'] ?? null) || $response['id_token'] === ''
            || (isset($response['statusCode']) && (string) $response['statusCode'] !== '0000')) {
            throw new HttpException(502, 'bKash authentication failed. Check the configured merchant credentials.');
        }

        return $this->token = $response['id_token'];
    }

    /**
     * Request transaction details from bKash.
     *
     * @return array<string, mixed>
     */
    public function searchTransaction(string $trxId): array
    {
        return $this->post(
            $this->http()->withHeaders([
                'Authorization' => $this->getToken(),
                'X-App-Key' => $this->appKey,
            ]),
            $this->transactionSearchUrl,
            ['trxID' => strtoupper(trim($trxId))],
        );
    }

    private function http(): PendingRequest
    {
        return Http::timeout(max(1, $this->timeout))
            ->withOptions(['verify' => $this->caBundle])
            ->acceptJson();
    }

    /** @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function post(PendingRequest $request, string $url, array $payload): array
    {
        try {
            $response = $request->post($url, $payload);
        } catch (ConnectionException) {
            throw new ServiceUnavailableHttpException(null, 'Unable to connect to bKash. Please try again.');
        }

        if (! $response->successful()) {
            throw new HttpException(502, 'bKash could not process the verification request.');
        }

        $data = $response->json();
        if (! is_array($data)) {
            throw new HttpException(502, 'bKash returned an invalid response.');
        }

        return $data;
    }

    /**
     * Validate transaction response against expected amount.
     *
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    public function validateTransaction(
        array $response,
        string $expectedAmount,
        string $trxId
    ): array {
        $actualAmount = isset($response['amount']) && is_scalar($response['amount']) ? (string) $response['amount'] : null;
        $statusCode = isset($response['statusCode']) ? (string) $response['statusCode'] : null;

        $reason = match (true) {
            ! preg_match('/^\d{1,10}(\.\d{1,2})?$/', $expectedAmount)
                || (float) $expectedAmount <= 0 => 'invalid_expected_amount',

            $statusCode !== null && (string) $statusCode !== '0000' => 'provider_error',

            empty($response['trxID']) => 'transaction_not_found',

            strtoupper(trim($trxId)) !== $response['trxID'] => 'transaction_id_mismatch',

            ($response['transactionStatus'] ?? '') !== 'Completed' => 'transaction_not_completed',

            ($response['currency'] ?? '') !== 'BDT' => 'currency_mismatch',

            $actualAmount === null
                || ! preg_match('/^\d{1,10}(\.\d{1,2})?$/', (string) $actualAmount) => 'invalid_transaction_amount',

            $this->minorUnits((string) $actualAmount) !== $this->minorUnits($expectedAmount) => 'amount_mismatch',

            default => null,
        };

        return [
            'verified' => $reason === null,
            'reason' => $reason,

            'message' => match ($reason) {
                null => 'Payment verified successfully.',
                'provider_error' => $response['statusMessage']
                    ?? 'bKash rejected the request.',
                'transaction_not_found' => 'Transaction not found.',
                'transaction_id_mismatch' => 'Transaction ID mismatch.',
                'transaction_not_completed' => 'Payment is not completed.',
                'currency_mismatch' => 'Invalid transaction currency.',
                'amount_mismatch' => "Amount mismatch: you entered BDT {$expectedAmount}, but the bKash transaction is BDT {$actualAmount}. Enter the matching amount or use another transaction.",
                'invalid_expected_amount' => 'Invalid expected amount.',
                'invalid_transaction_amount' => 'Invalid transaction amount.',
            },

            'trx_id' => $response['trxID'] ?? strtoupper(trim($trxId)),
            'expected_amount' => $expectedAmount,
            'actual_amount' => $actualAmount,
            'currency' => $response['currency'] ?? null,
            'transaction_status' => $response['transactionStatus'] ?? null,
            'provider_status_code' => $statusCode,
            'provider_message' => $response['statusMessage'] ?? null,
            'completed_time' => $response['completedTime'] ?? null,
            'customer_phone' => $response['customerMsisdn'] ?? $response['payerAccount'] ?? null,
        ];
    }

    private function minorUnits(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    /**
     * Search and verify transaction in a single call.
     *
     * @return array<string, mixed>
     */
    public function verifyTransaction(
        string $trxId,
        string $expectedAmount
    ): array {
        $response = $this->searchTransaction($trxId);

        return $this->validateTransaction(
            $response,
            $expectedAmount,
            $trxId
        );
    }
}
