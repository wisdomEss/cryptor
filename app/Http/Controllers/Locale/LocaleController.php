<?php

namespace App\Http\Controllers\Locale;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    /** Change la langue de l'interface : mémorisée sur ce navigateur et, si connecté, sur le compte. */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', Rule::in(SetLocale::supported())],
        ]);

        $request->user()?->update(['language' => $validated['locale']]);

        return back()->withCookie(cookie()->forever(SetLocale::COOKIE, $validated['locale']));
    }
}
