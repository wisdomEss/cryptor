<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limite de débit des formulaires sensibles que Fortify laisse sans limite : création de
 * compte et demande de réinitialisation (envoi d'e-mails à une adresse quelconque),
 * réinitialisation, confirmation du mot de passe et suppression du compte (essais de mot
 * de passe). La connexion et le second facteur ont déjà leurs limiteurs (FortifyServiceProvider).
 */
class ThrottleSensitiveForms
{
    /** Essais autorisés par minute et par adresse IP. */
    private const LIMITS = [
        'POST register' => 5,
        'POST forgot-password' => 5,
        'POST reset-password' => 5,
        'POST user/confirm-password' => 6,
        'DELETE settings/profile' => 6,
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $form = $request->method().' '.trim($request->path(), '/');
        $max = self::LIMITS[$form] ?? null;

        if ($max === null) {
            return $next($request);
        }

        $key = 'sensitive-form:'.sha1($form.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, $max)) {
            $seconds = RateLimiter::availableIn($key);

            throw new ThrottleRequestsException(
                __('Too many attempts. Please try again in :seconds seconds.', ['seconds' => $seconds]),
                null,
                ['Retry-After' => $seconds],
            );
        }

        RateLimiter::hit($key, 60);

        return $next($request);
    }
}
