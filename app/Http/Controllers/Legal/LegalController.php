<?php

namespace App\Http\Controllers\Legal;

use App\Http\Controllers\Controller;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Mentions légales, conditions d'utilisation et politique de confidentialité.
 *
 * Les textes sont des fichiers Markdown (resources/legal/{fr,en}/*.md), modifiables sans
 * toucher au code. Les valeurs propres à l'instance (éditeur, hébergeur, contact, durée de
 * conservation) viennent de la configuration et sont échappées avant insertion.
 */
class LegalController extends Controller
{
    public function notice(): Response
    {
        return $this->render('notice');
    }

    public function terms(): Response
    {
        return $this->render('terms');
    }

    public function privacy(): Response
    {
        return $this->render('privacy');
    }

    private function render(string $page): Response
    {
        $locale = in_array(app()->getLocale(), ['fr', 'en'], true) ? app()->getLocale() : 'en';
        $markdown = (string) file_get_contents(resource_path("legal/{$locale}/{$page}.md"));

        $missing = __('Not provided');
        $value = fn (string $key) => trim((string) config("cryptor.legal.{$key}")) ?: null;
        $contact = trim((string) config('cryptor.contact.email'));

        // Adresse facultative : sa ligne disparaît si elle n'est pas renseignée.
        if ($value('address') === null) {
            $markdown = str_replace("{address}\\\n", '', $markdown);
        }

        $markdown = strtr($markdown, [
            '{publisher}' => $this->escape($value('publisher') ?? $missing),
            '{address}' => $this->escape((string) $value('address')),
            '{hosting}' => $this->escape($value('hosting') ?? $missing),
            '{contact}' => filter_var($contact, FILTER_VALIDATE_EMAIL) ? "[{$this->escape($contact)}](mailto:{$contact})" : $this->escape($missing),
            '{retention}' => (string) (int) config('cryptor.public_verification.retention_days'),
            '{terms_url}' => route('legal.terms', absolute: false),
            '{privacy_url}' => route('legal.privacy', absolute: false),
        ]);

        // Le Markdown vient de nos fichiers ; HTML brut et liens dangereux refusés quand même.
        $html = Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $title = preg_match('/^# (.+)$/m', $markdown, $m) ? trim($m[1]) : '';

        return Inertia::render('legal/Show', [
            'page' => $page,
            'title' => $title,
            'html' => $html,
        ]);
    }

    /** Valeur de configuration insérée dans du Markdown : ni balise ni syntaxe interprétée. */
    private function escape(string $value): string
    {
        return addcslashes(e($value), '\\`*_{}[]()#+-.!|<>');
    }
}
