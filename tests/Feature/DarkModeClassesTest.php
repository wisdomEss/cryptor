<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Le thème sombre est disponible partout : une couleur claire fixée sans variante `dark:`
 * donnerait un bloc blanc (ou un texte noir illisible) au milieu d'une page sombre.
 * Les composants shadcn (components/ui) utilisent les jetons du thème et sont exclus.
 */
class DarkModeClassesTest extends TestCase
{
    private const COLORS = '(?:gray|slate|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)';

    /**
     * Listes de classes (attribut class, ou chaîne d'une liaison :class) qui fixent un fond clair
     * sans dark:bg-, ou un texte foncé sans dark:text-.
     *
     * @return list<string>
     */
    private function offenders(string $code): array
    {
        $lightBg = '/(?<![\w:-])bg-(?:white|'.self::COLORS.'-(?:50|100|200))(?![\w-])/';
        $darkText = '/(?<![\w:-])text-(?:black|'.self::COLORS.'-(?:700|800|900))(?![\w-])/';
        $found = [];

        // class="..." statique seulement : une liaison :class="a ? '...' : '...'" est analysée
        // chaîne par chaîne, pour qu'une branche sans variante sombre ne passe pas inaperçue.
        preg_match_all('/(?<![:\w-])class="([^"]*)"|\'([^\'\n]*)\'|`([^`]*)`/', $code, $m, PREG_SET_ORDER);

        foreach ($m as $match) {
            $classes = $match[1] ?: ($match[2] ?? '') ?: ($match[3] ?? '');

            if ((preg_match($lightBg, $classes) && ! str_contains($classes, 'dark:bg-'))
                || (preg_match($darkText, $classes) && ! preg_match('/dark:(?:hover:)?text-/', $classes))) {
                $found[] = trim(preg_replace('/\s+/', ' ', $classes));
            }
        }

        return $found;
    }

    public function test_light_colours_always_have_a_dark_variant(): void
    {
        $found = [];

        foreach (File::allFiles(resource_path('js')) as $file) {
            $path = str_replace('\\', '/', $file->getRelativePathname());
            if (! str_ends_with($path, '.vue') || str_starts_with($path, 'components/ui/')) {
                continue;
            }

            foreach ($this->offenders($file->getContents()) as $classes) {
                $found[] = "{$path} : {$classes}";
            }
        }

        $this->assertSame([], $found, "Couleurs claires sans variante dark: :\n".implode("\n", $found));
    }

    public function test_the_scan_finds_missing_variants(): void
    {
        $this->assertSame(
            ['bg-green-100 text-green-800', 'p-4 bg-white'],
            $this->offenders("<span :class=\"ok ? 'bg-green-100 text-green-800' : 'dark:bg-red-900'\"></span><div class=\"p-4 bg-white\"></div>"),
        );
        $this->assertSame([], $this->offenders(
            '<div class="bg-white dark:bg-gray-900 text-gray-900 dark:text-white"></div><i class="bg-blue-500 text-white"></i>',
        ));
    }
}
