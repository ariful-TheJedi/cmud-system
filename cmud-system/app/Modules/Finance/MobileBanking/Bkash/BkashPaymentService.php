<?php

namespace App\Modules\Finance\MobileBanking\Bkash;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\BadGatewayHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Verify a bKash transaction against the merchant's Search Transaction API.
 *
 * Provider credentials stay in Laravel configuration and never leave this service.
 */
class BkashPaymentService
{
    /** @return array<string, mixed> */
    public function verifyTransaction(string $trxId, string $expectedAmount): array
    {
        $config = config('services.bkash');
        $this->ensureConfigured($config);

        try {
            $token = $this->accessToken($config);
            $response = Http::timeout(30)
                ->withOptions(['verify' => $config['ca_bundle'] ?? true])
                ->acceptJson()
                ->withToken($token)
                ->withHeaders(['X-App-Key' => $config['app_key']])
                ->get($config['base_url'].'/checkout/payment/search/'.rawurlencode($trxId));
        } catch (ConnectionException) {
            throw new ServiceUnavailableHttpException(null, 'Unable to connect to bKash. Please try again.');
        }

        if (! $response->successful()) {
            throw new BadGatewayHttpException('bKash could not process the transaction verification request.');
        }

        $transaction = $response->json();
        if (! is_array($transaction)) {
            throw new BadGatewayHttpException('bKash returned an invalid transaction response.');
        }

        $providerTrxId = (string) ($transaction['trxID'] ?? '');
        $providerAmount = $this->amountInMinorUnits($transaction['amount'] ?? null);
        $expectedAmountInMinorUnits = $this->amountInMinorUnits($expectedAmount);
        $currency = strtoupper((string) ($transaction['currency'] ?? ''));
        $completed = strcasecmp((string) ($transaction['transactionStatus'] ?? ''), 'Completed') === 0;
        $trxMatches = hash_equals($trxId, $providerTrxId);
        $amountMatches = $providerAmount !== null && $providerAmount === $expectedAmountInMinorUnits;
        $currencyMatches = $currency === 'BDT';
        $providerStatusCode = isset($transaction['statusCode']) ? (string) $transaction['statusCode'] : null;
        $providerAccepted = $providerStatusCode === null || in_array($providerStatusCode, ['0000', '0'], true);
        $reason = match (true) {
            ! $providerAccepted || $providerTrxId === '' || $providerAmount === null => 'invalid_transaction',
            ! $trxMatches => 'transaction_id_mismatch',
            ! $completed => 'transaction_not_completed',
            ! $currencyMatches => 'currency_mismatch',
            ! $amountMatches => 'amount_mismatch',
            default => null,
        };
        $verified = $reason === null;

        return [
            'verified' => $verified,
            'valid' => $verified,
            'message' => $verified ? 'The bKash transaction is valid and the amount matches.' : $this->reasonMessage($reason),
            'reason' => $reason,
            'verification' => [
                'trx_id' => $providerTrxId !== '' ? $providerTrxId : $trxId,
                'amount' => $transaction['amount'] ?? null,
                'requested_amount' => number_format($expectedAmountInMinorUnits / 100, 2, '.', ''),
                'currency' => $currency !== '' ? $currency : null,
                'transaction_status' => $transaction['transactionStatus'] ?? null,
                'completed_time' => $transaction['completedTime'] ?? null,
                'customer_phone' => $transaction['customerMsisdn'] ?? null,
                'amount_matches' => $amountMatches,
                'transaction_id_matches' => $trxMatches,
                'currency_matches' => $currencyMatches,
                'is_completed' => $completed,
                'provider_message' => $transaction['statusMessage'] ?? null,
            ],
        ];
    }

    /** Give clients a clear explanation for each unsuccessful verification result. */
    private function reasonMessage(?string $reason): string
    {
        return match ($reason) {
            'invalid_transaction' => 'bKash could not find a valid transaction with this transaction ID.',
            'transaction_id_mismatch' => 'The transaction returned by bKash does not match the requested transaction ID.',
            'transaction_not_completed' => 'The bKash transaction has not completed.',
            'currency_mismatch' => 'The bKash transaction is not in BDT.',
            'amount_mismatch' => 'The bKash transaction amount does not match the requested amount.',
            default => 'The bKash transaction could not be verified.',
        };
    }

    /** @param array<string, mixed>|null $config */
    private function ensureConfigured(?array $config): void
    {
        foreach (['base_url', 'app_key', 'app_secret', 'username', 'password'] as $key) {
            if (! is_string($config[$key] ?? null) || trim($config[$key]) === '') {
                throw new ServiceUnavailableHttpException(null, 'bKash verification is not configured. Set the bKash credentials in the application environment.');
            }
        }
    }

    /** Request and cache the merchant access token using bKash's grant-token API. */
    private function accessToken(array $config): string
    {
        $cacheKey = 'bkash.access-token.'.hash('sha256', $config['base_url'].'|'.$config['app_key'].'|'.$config['username']);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = Http::timeout(30)
            ->withOptions(['verify' => $config['ca_bundle'] ?? true])
            ->acceptJson()
            ->withHeaders([
                'username' => $config['username'],
                'password' => $config['password'],
                'X-App-Key' => $config['app_key'],
            ])
            ->post($config['base_url'].'/checkout/token/grant', [
                'app_key' => $config['app_key'],
                'app_secret' => $config['app_secret'],
            ]);

        if (! $response->successful() || ! is_string($response->json('id_token')) || $response->json('id_token') === '') {
            throw new BadGatewayHttpException('bKash authentication failed. Check the configured merchant credentials.');
        }

        $ttl = max(60, min((int) $response->json('expires_in', 3300) - 60, 3500));
        Cache::put($cacheKey, $response->json('id_token'), now()->addSeconds($ttl));

        return $response->json('id_token');
    }

    /** Convert a decimal amount to minor units without binary-float comparison. */
    private function amountInMinorUnits(mixed $amount): ?int
    {
        if (! is_string($amount) && ! is_int($amount) && ! is_float($amount)) {
            return null;
        }

        $normalized = (string) $amount;
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $normalized)) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }
}
