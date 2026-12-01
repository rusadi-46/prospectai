<?php

namespace App\Providers;

use App\Domain\AI\Services\AiGate;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Psr\Http\Message\RequestInterface;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
        $this->guardAiCalls();
    }

    /**
     * Every outbound AI call (Claude, OpenAI-compatible) passes AiGate: blocked when AI is off or a 5-hour or
     * weekly token cap is reached, and real token usage is recorded. Non-AI requests are not touched or inspected.
     */
    protected function guardAiCalls(): void
    {
        Http::globalMiddleware(function (callable $handler) {
            return function (RequestInterface $request, array $options) use ($handler) {
                $gate = app(AiGate::class);
                if (! $gate->isAiUrl((string) $request->getUri())) {
                    return $handler($request, $options);
                }
                $gate->assertAllowed();

                $profile = AiGate::profileForUrl((string) $request->getUri());

                return $handler($request, $options)->then(function ($response) use ($gate, $profile) {
                    $gate->recordResponse($response, $profile);

                    return $response;
                });
            };
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    /** Outbound crawling is the app's riskiest action, so it is rate limited per user (and per IP as a fallback). */
    protected function configureRateLimiting(): void
    {
        $by = fn (Request $r) => (string) ($r->user()?->id ?? $r->ip());
        RateLimiter::for('discovery', fn (Request $r) => Limit::perMinute(10)->by('discovery:'.$by($r)));
        RateLimiter::for('crawl', fn (Request $r) => [Limit::perMinute(20)->by('crawl:'.$by($r)), Limit::perHour(200)->by('crawl-h:'.$by($r))]);
        RateLimiter::for('upload', fn (Request $r) => Limit::perMinute(10)->by('upload:'.$by($r)));
        RateLimiter::for('whatsapp', fn (Request $r) => Limit::perMinute(30)->by('whatsapp:'.$by($r)));
        // Public free-audit form: per visitor and a global daily ceiling, so the crawler cannot be used as a free proxy.
        RateLimiter::for('free-audit', fn (Request $r) => [
            Limit::perHour(3)->by('free-audit:'.$r->ip()),
            Limit::perDay((int) config('prospectai.free_audit.per_day', 30))->by('free-audit:all'),
        ]);
    }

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
