<?php

use App\Http\Middleware\EnsureVerifiedEmail;
use App\Http\Middleware\ForceHttpsRequest;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\ThrottleSensitiveForms;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Cookies lus aussi hors du groupe web (API publique) et dont la valeur est toujours
        // comparée à une liste fermée : inutile de les chiffrer.
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', SetLocale::COOKIE]);

        // `verified` est remplacé par une version pilotée par cryptor.require_verified_email.
        $middleware->alias(['verified' => EnsureVerifiedEmail::class]);

        // Avant tout le reste : une URL signée doit être revalidée avec le même schéma que celui de sa génération.
        $middleware->prepend(ForceHttpsRequest::class);

        $middleware->append(SecurityHeaders::class);

        // AddLinkHeadersForPreloadedAssets est volontairement absent : il recopie dans un en-tête HTTP
        // `Link` la liste des fichiers à précharger, que Vite met déjà dans le HTML (<link rel="modulepreload">).
        // Sur la page de connexion cet en-tête dépassait 5 Ko : nginx (tampon FastCGI de 4 Ko par défaut)
        // répondait « 502 Bad Gateway » et les cookies de session n'arrivaient jamais (d'où des erreurs 419).
        // SetLocale avant HandleInertiaRequests : la langue doit être fixée avant le partage des props.
        $middleware->web(append: [
            ThrottleSensitiveForms::class,
            HandleAppearance::class,
            SetLocale::class,
            HandleInertiaRequests::class,
        ]);

        // L'API publique répond dans la langue du visiteur (messages de vérification).
        $middleware->api(append: [
            SetLocale::class,
        ]);

        // Proxies dont on accepte les en-têtes X-Forwarded-* (IP réelle du client, schéma HTTPS).
        // TRUSTED_PROXIES : adresses séparées par des virgules, ou `*` (à n'utiliser que si le serveur
        // n'est joignable qu'à travers le proxy).
        $trusted = trim((string) env('TRUSTED_PROXIES', '192.168.40.10'));
        $middleware->trustProxies(at: $trusted === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $trusted)))));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })
    ->create();
