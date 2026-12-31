<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Assistente\GeminiDoPortal;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Ai\AiManager;
use Laravel\Ai\Providers\GeminiProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->afterResolving(AiManager::class, fn (AiManager $ia) => $ia->extend(
            'gemini',
            fn (Application $app, array $config) => new GeminiProvider(new GeminiDoPortal($app['events']), $config, $app['events']),
        ));
    }

    public function boot(): void
    {
        // O app espera o registro direto na resposta, sem um "data" em volta.
        JsonResource::withoutWrapping();

        // Fora de produção, consulta N+1 e atributo inexistente viram erro em vez de passar em silêncio.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Impede migrate:fresh, db:wipe e afins no banco de verdade.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // A documentação é pública, como a consulta.
        Gate::define('viewApiDocs', fn (?User $user) => true);

        // Limita tentativas de login por IP e por e-mail para conter força bruta distribuída.
        RateLimiter::for('login', function (Request $request) {
            $rawEmail = $request->input('email');
            $email = is_string($rawEmail) ? mb_strtolower($rawEmail) : '';
            $limites = [Limit::perMinute(5)->by('login-ip:'.$request->ip())];
            if ($email !== '') {
                $limites[] = Limit::perMinute(5)->by('login-email:'.hash('sha256', $email));
            }

            return $limites;
        });

        // Atrás de um proxy, sem isto todos os visitantes dividiriam o mesmo limite de requisições.
        if ($proxies = config('app.trusted_proxies')) {
            TrustProxies::at($proxies);
            TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        }
    }
}
