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
        private ?string $merchantAccount = null,
    ) {}

    /**
     * Authenticate with bKash and get access token.
     */
    private function getToken(): string
    {
        if ($this->token !== null) {
            return $this->token;
        }

        foreach ([
            $this->appKey,
            $this->appSecret,
            $this->username,
            $this->password,
        ] as $value) {
            if (trim($value) === '') {
                throw new ServiceUnavailableHttpException(
                    null,
                    'bKash verification credentials are not configured.'
                );
            }
        }

        if (
            trim($this->tokenUrl) === ''
            || trim($this->transactionSearchUrl) === ''
        ) {
            throw new ServiceUnavailableHttpException(
                null,
                'bKash verification endpoints are not configured.'
            );
        }

        $response = $this->post(
            $this->http()->withHeaders([
                'username' => $this->username,
                'password' => $this->password,
            ]),
            $this->tokenUrl,
            [
                'app_key' => $this->appKey,
                'app_secret' => $this->appSecret,
            ],
        );

        if (
            ! is_string($response['id_token'] ?? null)
            || trim($response['id_token']) === ''
            || (
                isset($response['statusCode'])
                && (string) $response['statusCode'] !== '0000'
            )
        ) {
            throw new HttpException(
                502,
                'bKash authentication failed. Check merchant credentials.'
            );
        }

        return $this->token = $response['id_token'];
    }

    /**
     * Search transaction details directly from bKash.
     *
     * @return array<string, mixed>
     */
    public function searchTransaction(string $trxId): array
    {
        $trxId = strtoupper(trim($trxId));

        if ($trxId === '') {
            throw new HttpException(
                422,
                'Transaction ID is required.'
            );
        }

        return $this->post(
            $this->http()->withHeaders([
                'Authorization' => $this->getToken(),
                'X-App-Key' => $this->appKey,
            ]),
            $this->transactionSearchUrl,
            [
                'trxID' => $trxId,
            ],
        );
    }

    /**
     * Configure HTTP client.
     */
    private function http(): PendingRequest
    {
        if ($this->caBundle === false) {
            throw new ServiceUnavailableHttpException(
                null,
                'SSL certificate verification must be enabled.'
            );
        }

        return Http::timeout(max(1, $this->timeout))
            ->connectTimeout(10)
            ->withOptions([
                'verify' => $this->caBundle,
                'allow_redirects' => false,
            ])
            ->acceptJson()
            ->asJson();
    }

    /**
     * Send POST request to bKash.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function post(
        PendingRequest $request,
        string $url,
        array $payload
    ): array {
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new ServiceUnavailableHttpException(
                null,
                'bKash endpoint must use HTTPS.'
            );
        }

        try {
            $response = $request->post($url, $payload);
        } catch (ConnectionException) {
            throw new ServiceUnavailableHttpException(
                null,
                'Unable to connect to bKash. Please try again.'
            );
        }

        if (! $response->successful()) {
            throw new HttpException(
                502,
                'bKash could not process the verification request.'
            );
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new HttpException(
                502,
                'bKash returned an invalid response.'
            );
        }

        return $data;
    }

    /**
     * Validate input against original bKash server response.
     *
     * @param array<string, mixed> $response
     * @return array<string, mixed>
     */
    public function validateTransaction(
        array $response,
        string $expectedAmount,
        string $trxId,
        string $expectedPayerPhone
    ): array {
        // Normalize user inputs.
        $trxId = strtoupper(trim($trxId));
        $expectedAmount = trim($expectedAmount);
        $expectedPhone = $this->normalizePhone(
            $expectedPayerPhone
        );

        // Extract original bKash server response.
        $actualTrxId = $this->stringValue(
            $response['trxID'] ?? null
        );

        $actualAmount = $this->stringValue(
            $response['amount'] ?? null
        );

        $statusCode = $this->stringValue(
            $response['statusCode'] ?? null
        );

        $transactionStatus = $this->stringValue(
            $response['transactionStatus'] ?? null
        );

        $currency = $this->stringValue(
            $response['currency'] ?? null
        );

        $actualMerchant = $this->stringValue(
            $response['organizationShortCode'] ?? null
        );

        // Extract payer phone number from bKash.
        $payerAccount = $this->stringValue(
            $response['payerAccount'] ?? null
        );

        $customerMsisdn = $this->stringValue(
            $response['customerMsisdn'] ?? null
        );

        $actualPayerPhone = $payerAccount !== ''
            ? $payerAccount
            : $customerMsisdn;

        $actualPhone = $this->normalizePhone(
            $actualPayerPhone
        );

        $expectedMerchant = trim(
            $this->merchantAccount ?? ''
        );

        // All conditions must pass.
        $reason = match (true) {

            // Validate user inputs.
            $trxId === ''
                => 'invalid_transaction_id',

            ! $this->isValidAmount($expectedAmount)
                => 'invalid_expected_amount',

            ! $this->isValidPhone($expectedPhone)
                => 'invalid_payer_phone',

            // Validate bKash response status.
            $statusCode !== '0000'
                => 'provider_error',

            $actualTrxId === ''
                => 'transaction_not_found',

            // Compare transaction ID.
            $trxId !== $actualTrxId
                => 'transaction_id_mismatch',

            // Check transaction completion.
            $transactionStatus !== 'Completed'
                => 'transaction_not_completed',

            // Check currency.
            $currency !== 'BDT'
                => 'currency_mismatch',

            // Validate returned amount.
            ! $this->isValidAmount($actualAmount)
                => 'invalid_transaction_amount',

            // Compare amounts using integer minor units.
            $this->minorUnits($expectedAmount)
                !== $this->minorUnits($actualAmount)
                => 'amount_mismatch',

            // Check payer phone availability.
            $actualPayerPhone === ''
                => 'payer_phone_unavailable',

            ! $this->isValidPhone($actualPhone)
                => 'invalid_transaction_payer_phone',

            // Compare payer phone number.
            $expectedPhone !== $actualPhone
                => 'payer_phone_mismatch',

            // Verify merchant account when configured.
            $expectedMerchant !== ''
                && $actualMerchant === ''
                => 'merchant_account_unavailable',

            $expectedMerchant !== ''
                && $expectedMerchant !== $actualMerchant
                => 'merchant_account_mismatch',

            default => null,
        };

        return [
            'verified' => $reason === null,

            'reason' => $reason,

            'message' => match ($reason) {
                null =>
                    'Payment verified successfully.',

                'invalid_transaction_id' =>
                    'Enter a valid transaction ID.',

                'invalid_expected_amount' =>
                    'Enter a valid payment amount.',

                'invalid_payer_phone' =>
                    'Enter a valid payer mobile number.',

                'provider_error' =>
                    'bKash could not verify this transaction.',

                'transaction_not_found' =>
                    'Transaction not found.',

                'transaction_id_mismatch' =>
                    'Transaction ID does not match.',

                'transaction_not_completed' =>
                    'Payment is not completed.',

                'currency_mismatch' =>
                    'Invalid transaction currency.',

                'invalid_transaction_amount' =>
                    'bKash returned an invalid transaction amount.',

                'amount_mismatch' =>
                    "Amount mismatch. Entered BDT {$expectedAmount}, "
                    . "but bKash returned BDT {$actualAmount}.",

                'payer_phone_unavailable' =>
                    'bKash did not return the payer mobile number.',

                'invalid_transaction_payer_phone' =>
                    'bKash returned an invalid payer mobile number.',

                'payer_phone_mismatch' =>
                    'Payer mobile number does not match.',

                'merchant_account_unavailable' =>
                    'bKash did not return the merchant account.',

                'merchant_account_mismatch' =>
                    'Payment does not belong to the configured merchant.',

                default =>
                    'Payment verification failed.',
            },

            'trx_id' => $actualTrxId !== ''
                ? $actualTrxId
                : $trxId,

            'expected_amount' => $expectedAmount,

            'actual_amount' => $actualAmount !== ''
                ? $actualAmount
                : null,

            'expected_payer_phone' => $expectedPhone,

            'customer_phone' => $actualPhone !== ''
                ? $actualPhone
                : null,

            'currency' => $currency,

            'transaction_status' => $transactionStatus,

            'provider_status_code' => $statusCode,

            'provider_message' => $response['statusMessage'] ?? null,

            'completed_time' => $response['completedTime'] ?? null,

            'merchant_account' => $actualMerchant !== ''
                ? $actualMerchant
                : null,

            'transaction_type' => $response['transactionType'] ?? null,
        ];
    }

    /**
     * Safely extract string values from provider response.
     */
    private function stringValue(mixed $value): string
    {
        return is_string($value) || is_int($value)
            ? trim((string) $value)
            : '';
    }

    /**
     * Normalize Bangladesh mobile phone numbers.
     */
    private function normalizePhone(string $phone): string
    {
        $phone = preg_replace(
            '/[\s()\-]+/',
            '',
            trim($phone)
        ) ?? '';

        if (str_starts_with($phone, '+880')) {
            $phone = '0' . substr($phone, 4);
        } elseif (str_starts_with($phone, '00880')) {
            $phone = '0' . substr($phone, 5);
        } elseif (str_starts_with($phone, '880')) {
            $phone = '0' . substr($phone, 3);
        }

        return $phone;
    }

    /**
     * Validate Bangladesh mobile phone number.
     */
    private function isValidPhone(string $phone): bool
    {
        return preg_match(
            '/^01[3-9][0-9]{8}$/D',
            $phone
        ) === 1;
    }

    /**
     * Validate payment amount.
     */
    private function isValidAmount(string $amount): bool
    {
        return preg_match(
            '/^[0-9]{1,10}(\.[0-9]{1,2})?$/D',
            $amount
        ) === 1
            && $this->minorUnits($amount) > 0;
    }

    /**
     * Convert amount to integer minor units (paisa).
     * Avoid floating-point comparison errors.
     */
    private function minorUnits(string $amount): int
    {
        [$whole, $fraction] = array_pad(
            explode('.', $amount, 2),
            2,
            ''
        );

        return ((int) $whole * 100)
            + (int) str_pad($fraction, 2, '0');
    }

    /**
     * Search and verify transaction in a single call.
     *
     * All three input parameters are mandatory.
     *
     * @return array<string, mixed>
     */
    public function verifyTransaction(
        string $trxId,
        string $expectedAmount,
        string $expectedPayerPhone
    ): array {
        $trxId = strtoupper(trim($trxId));
        $expectedAmount = trim($expectedAmount);

        // Validate inputs before making any bKash API request.
        if ($trxId === '') {
            throw new HttpException(
                422,
                'Transaction ID is required.'
            );
        }

        if (! $this->isValidAmount($expectedAmount)) {
            throw new HttpException(
                422,
                'Enter a valid payment amount.'
            );
        }

        if (
            ! $this->isValidPhone(
                $this->normalizePhone($expectedPayerPhone)
            )
        ) {
            throw new HttpException(
                422,
                'Enter a valid payer mobile number.'
            );
        }

        // Retrieve the original transaction from bKash.
        $response = $this->searchTransaction($trxId);

        // Compare user input against bKash server response.
        return $this->validateTransaction(
            $response,
            $expectedAmount,
            $trxId,
            $expectedPayerPhone
        );
    }
}
