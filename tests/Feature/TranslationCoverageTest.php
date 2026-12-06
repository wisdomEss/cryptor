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

    public function test_the_scan_finds_the_messages(): void
    {
        // Garde-fou du test lui-même : si l'expression régulière ne trouvait plus rien,
        // le test précédent passerait sans rien vérifier.
        $strings = $this->backendStrings();

        $this->assertContains('Key pair generated successfully.', $strings);
        $this->assertContains('Cannot delete default key. Set another key as default first.', $strings);
        $this->assertContains('The key cannot be valid beyond its certificate (:date).', $strings);
        $this->assertContains('The document is authentic and the signature is valid.', $strings);
    }

    public function test_french_file_has_no_empty_translation(): void
    {
        $empty = array_keys(array_filter($this->french(), fn ($v) => ! is_string($v) || trim($v) === ''));

        $this->assertSame([], $empty);
    }
}
