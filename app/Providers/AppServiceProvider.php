<?php

namespace App\Providers;

use App\Domain\AI\Services\AiGate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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
        $this->guardAiCalls();
    }

    /**
     * Every outbound AI call (Claude, OpenAI-compatible) passes AiGate: blocked when AI is off or the monthly
     * token cap is reached, and real token usage is recorded. Non-AI requests are not touched or inspected.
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

                return $handler($request, $options)->then(function ($response) use ($gate) {
                    $gate->recordResponse($response);

                    return $response;
                });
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
