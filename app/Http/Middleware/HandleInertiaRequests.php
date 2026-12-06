<?php

namespace App\Http\Middleware;

use App\Support\PublicContact;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // Langue courante (fixée par SetLocale) et langues proposées dans le sélecteur.
            'locale' => app()->getLocale(),
            'locales' => config('cryptor.locales'),
            // Coordonnées de contact de l'instance (CRYPTOR_CONTACT_*), null si non configurées.
            'contact' => PublicContact::toArray(),
            // Seuls les champs réellement affichés (en-tête, page profil) : partager le modèle
            // entier envoyait à chaque page le rôle, le téléphone, les préférences, le nombre
            // d'échecs de connexion et la date de verrouillage du compte.
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'email_verified_at' => $request->user()->email_verified_at?->toIso8601String(),
                    'two_factor_enabled' => (bool) $request->user()->two_factor_secret,
                ] : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
