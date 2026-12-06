<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Dans un formulaire, un <button> sans attribut `type` est un bouton d'envoi : cliquer sur
 * « À propos de ce format » signait le document, et « Annuler » supprimait le compte.
 * Tout bouton placé dans un <form> (ou un <Form> d'Inertia) doit donc déclarer son type :
 * `type="submit"` pour l'envoi, `type="button"` pour le reste.
 */
class FormButtonTypeTest extends TestCase
{
    public function test_every_button_inside_a_form_declares_its_type(): void
    {
        $offenders = [];

        foreach (File::allFiles(resource_path('js')) as $file) {
            if ($file->getExtension() !== 'vue' || str_contains($file->getPathname(), '/components/ui/')) {
                continue;
            }

            $code = $file->getContents();
            preg_match_all('/<(form|Form)\b.*?<\/\1>/s', $code, $forms, PREG_OFFSET_CAPTURE);

            foreach ($forms[0] as [$form, $offset]) {
                // Boutons, et déclencheurs reka-ui qui rendent eux-mêmes un <button>.
                preg_match_all('/<(Button|button|TooltipTrigger)\b([^>]*)>/s', $form, $buttons, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

                foreach ($buttons as $button) {
                    $attributes = $button[2][0];

                    if (! preg_match('/(?<![\w:-])type=|(?<![\w-])as-child\b/', $attributes)) {
                        $line = substr_count($code, "\n", 0, $offset + $button[0][1]) + 1;
                        $offenders[] = $file->getRelativePathname().':'.$line;
                    }
                }
            }
        }

        $this->assertSame([], $offenders, 'Bouton sans type dans un formulaire (envoi involontaire) : '.implode(', ', $offenders));
    }
}
