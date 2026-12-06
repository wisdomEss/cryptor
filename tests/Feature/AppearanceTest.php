<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Le thème choisi (cookie `appearance`, non chiffré) est appliqué dès le HTML, pour tous,
 * connectés ou non. Le cookie est modifiable par le client : seule une valeur connue est reprise.
 */
class AppearanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_dark_theme_is_applied_from_the_first_byte_for_guests(): void
    {
        $html = $this->withUnencryptedCookie('appearance', 'dark')->get('/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<html[^>]*class="dark"/', $html);
        $this->assertStringContainsString("const appearance = 'dark';", $html);
    }

    public function test_light_and_system_do_not_force_dark(): void
    {
        foreach (['light', 'system'] as $value) {
            $html = $this->withUnencryptedCookie('appearance', $value)->get('/login')->getContent();

            $this->assertDoesNotMatchRegularExpression('/<html[^>]*class="dark"/', $html);
            $this->assertStringContainsString("const appearance = '{$value}';", $html);
        }
    }

    public function test_an_unknown_cookie_value_is_not_copied_into_the_page_script(): void
    {
        $html = $this->withUnencryptedCookie('appearance', 'x\\')->get('/')->getContent();

        $this->assertStringContainsString("const appearance = 'system';", $html);
        $this->assertStringNotContainsString("'x\\'", $html);
    }
}
