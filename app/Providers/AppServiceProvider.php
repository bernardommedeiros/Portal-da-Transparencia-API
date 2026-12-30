<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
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

        // Atrás de um proxy, sem isto todos os visitantes dividiriam o mesmo limite de requisições.
        if ($proxies = config('app.trusted_proxies')) {
            TrustProxies::at($proxies);
            TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        }
    }
}
