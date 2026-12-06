<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Choisit la langue de la requête : cookie, puis compte, puis navigateur (voir config/cryptor.php).
 */
class SetLocale
{
    public const COOKIE = 'locale';

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale(self::resolve($request));

        return $next($request);
    }

    public static function resolve(Request $request): string
    {
        $supported = self::supported();

        $cookie = $request->cookie(self::COOKIE);
        if (is_string($cookie) && in_array($cookie, $supported, true)) {
            return $cookie;
        }

        $saved = $request->user()?->language;
        if (is_string($saved) && in_array($saved, $supported, true)) {
            return $saved;
        }

        // La langue par défaut en tête : c'est celle que Symfony renvoie si rien ne correspond.
        $default = (string) config('cryptor.default_locale', 'en');

        return (string) $request->getPreferredLanguage(array_values(array_unique([$default, ...$supported])));
    }

    /** @return list<string> */
    public static function supported(): array
    {
        return array_keys(config('cryptor.locales', ['en' => 'English']));
    }
}
