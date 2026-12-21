<?php

namespace App\Providers;

use App\Mail\Transport\BrevoTransport;
use App\Services\AI\AiProvider;
use App\Services\AI\GeminiProvider;
use App\Services\AI\OpenAiProvider;
use App\Services\AI\OpenRouterProvider;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->registerAiProvider();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Mail::extend('brevo', function (array $config): BrevoTransport {
            $key = $config['key'] ?? null;

            if (! is_string($key) || $key === '') {
                throw new InvalidArgumentException('BREVO_API_KEY is not set.');
            }

            return new BrevoTransport($key, (int) ($config['timeout'] ?? 30));
        });

        // Wayfinder runs in the build container before Render provides the public origin.
        // Keep browser links relative and pin signed mail links at HTTP request time.
        if (app()->isProduction() && ! app()->runningInConsole()) {
            // Render terminates TLS upstream. Signed URLs must validate with the public scheme.
            if (str_ends_with((string) parse_url(config('app.url'), PHP_URL_HOST), '.onrender.com')) {
                request()->server->set('HTTPS', 'on');
            }
            URL::forceScheme('https');
            URL::useOrigin(config('app.url'));
        }

        $this->configureDefaults();
        $this->configureRateLimiting();
    }

    /**
     * Cap the routes that cost money or storage.
     *
     * Every one of these sits behind `auth`, so the user — and their id — is
     * always present by the time the limiter runs.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('ai-analysis', fn (Request $request) => Limit::perHour(5)
            ->by((string) $request->user()->id));

        RateLimiter::for('uploads', fn (Request $request) => Limit::perHour(10)
            ->by((string) $request->user()->id));

        RateLimiter::for('applications', fn (Request $request) => Limit::perHour(20)
            ->by((string) $request->user()->id));
    }

    /**
     * Resolve the AI vendor named by `AI_PROVIDER`.
     */
    protected function registerAiProvider(): void
    {
        $this->app->singleton(AiProvider::class, function (): AiProvider {
            $provider = config('services.ai_provider');

            return match ($provider) {
                'gemini' => new GeminiProvider,
                'openai' => new OpenAiProvider,
                'ollama' => new OpenAiProvider(true),
                'openrouter' => new OpenRouterProvider,
                default => throw new InvalidArgumentException(
                    sprintf(
                        'Unsupported AI_PROVIDER [%s]. Expected "gemini", "openrouter", "ollama" or "openai".',
                        is_string($provider) ? $provider : gettype($provider)
                    )
                ),
            };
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
