<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Http\Middleware\RequireAccountMail;
use App\Services\AccountMailBudget;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Avoid disclosing whether an address exists or recently requested a link.
        foreach ([
            SuccessfulPasswordResetLinkRequestResponse::class,
            FailedPasswordResetLinkRequestResponse::class,
        ] as $contract) {
            $this->app->bind($contract, fn () => new \Laravel\Fortify\Http\Responses\SuccessfulPasswordResetLinkRequestResponse(
                'If an account exists, a password reset link will be sent.'
            ));
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        config(['auth.verification.expire' => 1440, 'auth.passwords.users.throttle' => 3600]);
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
        $this->app->booted(function (): void {
            if ($this->app->routesAreCached()) {
                return;
            }
            foreach (Route::getRoutes()->getRoutes() as $route) {
                if ($route->named('register.store', 'password.email', 'password.update')) {
                    $route->middleware('throttle:account');
                }
                if ($route->named('register.store', 'password.email', 'verification.send')) {
                    $route->middleware(RequireAccountMail::class);
                }
            }
        });
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'mailUnavailable' => RequireAccountMail::unavailable(),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'waiting' => AccountMailBudget::waiting($request->user()->email),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/register', [
            'mailUnavailable' => RequireAccountMail::unavailable(),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('account', fn (Request $request) => Limit::perMinute(5)
            ->by($request->route()->getName().'|'.$request->ip()));

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}
