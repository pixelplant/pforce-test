<?php

namespace App\Providers;

use App\Integrations\Pixelforge\PixelforgeClient;
use App\Integrations\Pixelforge\WebhookSignature;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PixelforgeClient::class, fn () => new PixelforgeClient(
            baseUrl: config('services.pixelforge.base_url'),
            apiKey: config('services.pixelforge.api_key'),
            timeout: config('services.pixelforge.timeout'),
        ));

        $this->app->singleton(WebhookSignature::class, fn () => new WebhookSignature(
            secret: (string) config('services.pixelforge.webhook_secret'),
            toleranceSeconds: config('services.pixelforge.webhook_tolerance'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // Behind Cloudflare Tunnel / Laravel Cloud the app receives plain HTTP from the proxy,
        // so generated URLs and redirects would be http:// on an https page.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // `composer dev` also runs the scheduler, which polls generations whose webhooks went missing.
        DevCommands::artisan('schedule:work', 'scheduler');

        if (config('app.dev_without_vite')) {
            DevCommands::except('vite');
        }

        RateLimiter::for('generations', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(600)->by($request->ip()));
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
