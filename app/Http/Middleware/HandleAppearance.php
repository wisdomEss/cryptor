<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class HandleAppearance
{
    public const VALUES = ['light', 'dark', 'system'];

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Le cookie est écrit par le navigateur, donc modifiable : seule une valeur connue
        // est recopiée dans le script en ligne de app.blade.php.
        $appearance = $request->cookie('appearance');

        View::share('appearance', in_array($appearance, self::VALUES, true) ? $appearance : 'system');

        return $next($request);
    }
}
