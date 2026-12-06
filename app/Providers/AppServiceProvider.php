<?php

namespace App\Providers;

use App\Support\Push\FirebaseAccessToken;
use App\Support\Push\FirebasePushMessenger;
use App\Support\Push\PushMessenger;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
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
        $this->app->singleton(FirebaseAccessToken::class);
        $this->app->bind(PushMessenger::class, FirebasePushMessenger::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('registration', function (Request $request): array {
            $email = mb_strtolower((string) $request->input('email', ''));

            return [
                Limit::perMinute(60)->by($request->ip()),
                Limit::perMinute(60)->by('registration:'.($email !== '' ? $email : $request->ip())),
            ];
        });

        RateLimiter::for('password-reset', function (Request $request): array {
            $email = mb_strtolower((string) $request->input('email', ''));

            return [
                Limit::perMinute(60)->by($request->ip()),
                Limit::perMinute(60)->by('password-reset:'.($email !== '' ? $email : $request->ip())),
            ];
        });

        RateLimiter::for('api-login', function (Request $request): mixed {
            $login = mb_strtolower(trim((string) $request->input('login', '')));

            return Limit::perMinute(5)
                ->by(($login !== '' ? $login : $request->ip()).'|'.$request->ip())
                ->response(fn () => response()->json([
                    'message' => __('Too many login attempts. Please try again later.'),
                ], 429));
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
