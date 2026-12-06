<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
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
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // Derrière un proxy qui termine le TLS, la requête arrive en HTTP : sans cela, toutes les
        // URLs générées (assets Vite, liens, redirections) seraient en http:// et bloquées par le navigateur.
        if (config('cryptor.force_https')) {
            URL::forceScheme('https');

            // Site servi en HTTPS : cookie de session `Secure` par défaut, même si
            // SESSION_SECURE_COOKIE a été oublié dans le .env (il n'est jamais envoyé en clair).
            if (config('session.secure') === null) {
                config(['session.secure' => true]);
            }
        }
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
            : null
        );
    }
}
