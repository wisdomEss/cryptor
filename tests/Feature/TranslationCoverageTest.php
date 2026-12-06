<?php

namespace Tests\Feature;

use App\Exceptions\UserFacingException;
use App\Services\Verification\SignatureVerifier;
use Illuminate\Support\Facades\File;
use ReflectionClassConstant;
use Tests\TestCase;

/**
 * Tout texte affichable a sa traduction française : un oubli s'afficherait en anglais
 * au milieu d'une page française.
 */
class TranslationCoverageTest extends TestCase
{
    /** @return array<string, string> */
    private function french(): array
    {
        return json_decode(File::get(lang_path('fr.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Textes sources du backend : arguments littéraux de __() et de UserFacingException,
     * plus les messages passés à __() par une variable ou une constante (vérificateur, message générique).
     *
     * @return list<string>
     */
    private function backendStrings(): array
    {
        $strings = [];
        $literal = "'((?:[^'\\\\]|\\\\.)*)'";

        foreach (File::allFiles(app_path()) as $file) {
            $code = $file->getContents();
            preg_match_all('/(?:\b__\(|new UserFacingException\()\s*'.$literal.'/', $code, $m);

            foreach ($m[1] as $raw) {
                $strings[] = stripslashes($raw);
            }
        }

        $messages = (new ReflectionClassConstant(SignatureVerifier::class, 'MESSAGES'))->getValue();

        return array_values(array_unique([...$strings, ...array_values($messages), UserFacingException::GENERIC]));
    }

    public function test_every_backend_message_has_a_french_translation(): void
    {
        $french = $this->french();
        $missing = array_values(array_filter($this->backendStrings(), fn ($s) => ! isset($french[$s])));

        $this->assertSame([], $missing, "Textes sans traduction dans lang/fr.json :\n".implode("\n", $missing));
    }

    /**
     * Clés littérales de t('...'), $t('...'), tc('...') et $tc('...') dans le front (hors fichiers générés par Wayfinder).
     *
     * @return list<string>
     */
    private function frontendStrings(): array
    {
        $strings = [];

        foreach (File::allFiles(resource_path('js')) as $file) {
            $path = str_replace('\\', '/', $file->getRelativePathname());
            if (preg_match('#^(routes|actions|wayfinder)/#', $path) || ! preg_match('/\.(vue|ts)$/', $path)) {
                continue;
            }

            preg_match_all('/(?<![\w.])\$?tc?\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")/', $file->getContents(), $m);

            foreach ($m[1] as $i => $single) {
                $strings[] = stripslashes($single !== '' ? $single : $m[2][$i]);
            }
        }

        return array_values(array_unique(array_filter($strings, fn ($s) => $s !== '')));
    }

    public function test_every_interface_text_has_a_french_translation(): void
    {
        $french = $this->french();
        $missing = array_values(array_filter($this->frontendStrings(), fn ($s) => ! isset($french[$s])));

        $this->assertSame([], $missing, "Textes de l'interface sans traduction dans lang/fr.json :\n".implode("\n", $missing));
    }

    public function test_the_scan_finds_the_messages(): void
    {
        // Garde-fou du test lui-même : si l'expression régulière ne trouvait plus rien,
        // le test précédent passerait sans rien vérifier.
        $strings = $this->backendStrings();

        $this->assertContains('Key pair generated successfully.', $strings);
        $this->assertContains('Cannot delete default key. Set another key as default first.', $strings);
        $this->assertContains('The key cannot be valid beyond its certificate (:date).', $strings);
        $this->assertContains('The document is authentic and the signature is valid.', $strings);

        $interface = $this->frontendStrings();
        $this->assertContains('Log in to your account', $interface);
        $this->assertContains("Don't have an account?", $interface);
        $this->assertContains(':first–:last of :total', $interface);
        $this->assertContains(':count key found|:count keys found', $interface);
    }

    /**
     * Lignes du front qui contiennent du français écrit en dur (lettres accentuées) en dehors
     * des commentaires et des clés de t() / $t() / tc() / $tc().
     *
     * @return list<string>
     */
    private function hardCodedFrench(string $code): array
    {
        $code = preg_replace('/<!--.*?-->/s', '', $code);
        $code = preg_replace('#/\*.*?\*/#s', '', $code);
        $code = preg_replace('#(^|[^:])//.*$#m', '$1', $code);
        $code = preg_replace('/\$?tc?\(\s*(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")/', 'T(', $code);

        return array_values(array_filter(
            array_map('trim', explode("\n", $code)),
            fn ($line) => preg_match('/[àâçéèêëîïôûùüÿœÀÂÇÉÈÊ’]/u', $line) === 1,
        ));
    }

    public function test_interface_has_no_hard_coded_french_text(): void
    {
        // L'anglais est la langue source : un texte français écrit en dur resterait en
        // français pour un visiteur anglophone.
        $found = [];

        foreach (File::allFiles(resource_path('js')) as $file) {
            $path = str_replace('\\', '/', $file->getRelativePathname());
            if (preg_match('#^(routes|actions|wayfinder)/#', $path) || ! preg_match('/\.(vue|ts)$/', $path)) {
                continue;
            }

            foreach ($this->hardCodedFrench($file->getContents()) as $line) {
                $found[] = "{$path} : {$line}";
            }
        }

        $this->assertSame([], $found, "Texte français en dur (à passer par \$t() avec une clé anglaise) :\n".implode("\n", $found));
    }

    public function test_the_hard_coded_french_scan_finds_text(): void
    {
        $this->assertSame(['<h1>Vérification publique</h1>'], $this->hardCodedFrench("<h1>Vérification publique</h1>\n<p>{{ \$t('Verify') }}</p>"));
        $this->assertSame([], $this->hardCodedFrench("<!-- Résultat -->\n// Détails\n{{ \$t('Café') }}\nconst a = t(\"Déjà\");"));
    }

    public function test_french_file_has_no_empty_translation(): void
    {
        $empty = array_keys(array_filter($this->french(), fn ($v) => ! is_string($v) || trim($v) === ''));

        $this->assertSame([], $empty);
    }
}
