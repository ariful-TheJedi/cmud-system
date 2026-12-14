<?php

namespace App\Providers;

use App\Modules\Finance\MobileBanking\Bkash\BkashPaymentService;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(BkashPaymentService::class, function (): BkashPaymentService {
            $config = config('services.bkash', []);
            $baseUrl = rtrim((string) ($config['base_url'] ?? ''), '/');
            $caBundle = $config['ca_bundle'] ?? true;
            if (is_string($caBundle)) {
                $caBundle = $caBundle === '' ? true : (realpath($caBundle) ?: base_path($caBundle));
            }

            return new BkashPaymentService(
                appKey: (string) ($config['app_key'] ?? ''),
                appSecret: (string) ($config['app_secret'] ?? ''),
                username: (string) ($config['username'] ?? ''),
                password: (string) ($config['password'] ?? ''),
                tokenUrl: (string) ($config['token_url'] ?? ($baseUrl !== '' ? $baseUrl.'/tokenized/checkout/token/grant' : '')),
                transactionSearchUrl: (string) ($config['transaction_search_url'] ?? ($baseUrl !== '' ? $baseUrl.'/tokenized/checkout/general/searchTransaction' : '')),
                caBundle: $caBundle,
                timeout: (int) ($config['timeout'] ?? 30),
                merchantAccount: isset($config['merchant_account']) ? (string) $config['merchant_account'] : null,
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::before(function ($user): ?bool {
            return $user->is_active && $user->is_super_admin ? true : null;
        });

        $this->configureDefaults();
        $this->configurePaymentRateLimiting();
    }

    /** Keep automatic verification separate from the shared payment submission quota. */
    private function configurePaymentRateLimiting(): void
    {
        RateLimiter::for('bkash-verification', function (Request $request): Limit {
            $key = $request->user() ? 'user:'.$request->user()->getAuthIdentifier() : 'ip:'.$request->ip();

            return Limit::perMinute(30)->by($key)->response(fn (Request $request, array $headers) => response()->json([
                'message' => 'Too many bKash verification requests. Please wait before trying again.',
            ], 429, $headers));
        });

        // Tuition, other expenses, and initial enrollment payments share this
        // counter so switching endpoints cannot bypass the submission limit.
        RateLimiter::for('student-payment-submissions', function (Request $request): Limit {
            $key = $request->user() ? 'user:'.$request->user()->getAuthIdentifier() : 'ip:'.$request->ip();

            return Limit::perMinute(20)->by($key)->response(fn (Request $request, array $headers) => response()->json([
                'message' => 'Too many payment submissions. Please wait before trying again.',
            ], 429, $headers));
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
