<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Mentions légales, conditions d'utilisation et confidentialité : publiques, dans les deux
 * langues, avec les informations de l'instance ; acceptation des conditions à l'inscription.
 */
class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_legal_pages_are_public_in_both_languages(): void
    {
        config([
            'cryptor.legal.publisher' => 'Jeanne Martin',
            'cryptor.legal.hosting' => 'Hébergeur Exemple, Paris',
            'cryptor.contact.email' => 'contact@exemple.org',
        ]);

        foreach (['notice', 'terms', 'privacy'] as $page) {
            foreach (['fr' => 'Jeanne Martin', 'en' => 'Jeanne Martin'] as $locale => $publisher) {
                $props = $this->withUnencryptedCookie('locale', $locale)->get(route("legal.{$page}"))->assertOk()
                    ->viewData('page')['props'];

                $this->assertNotSame('', $props['title']);
                $this->assertStringContainsString($publisher, $props['html']);
                $this->assertStringNotContainsString('{', $props['html'], "Variable non remplacée ({$locale}/{$page}).");
            }
        }

        $terms = $this->withUnencryptedCookie('locale', 'fr')->get(route('legal.terms'))->viewData('page')['props']['html'];
        $this->assertStringContainsString('signatures électroniques simples', $terms);
        $this->assertStringContainsString("n'est pas un prestataire de services de confiance qualifié", html_entity_decode($terms, ENT_QUOTES));
        $this->assertStringContainsString('mailto:contact@exemple.org', $terms);
    }

    public function test_instance_values_cannot_inject_markup(): void
    {
        config(['cryptor.legal.publisher' => '<script>alert(1)</script> [lien](javascript:alert(1))']);

        $html = $this->get(route('legal.notice'))->viewData('page')['props']['html'];

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('href="javascript', $html);
    }

    public function test_missing_values_are_shown_as_not_provided(): void
    {
        config(['cryptor.legal.publisher' => '', 'cryptor.legal.hosting' => '', 'cryptor.legal.address' => '']);

        $html = $this->withUnencryptedCookie('locale', 'en')->get(route('legal.notice'))->viewData('page')['props']['html'];

        $this->assertStringContainsString('Not provided', $html);
    }

    public function test_registration_requires_accepting_the_terms_and_records_it(): void
    {
        $payload = [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ];

        $this->post(route('register.store'), $payload)->assertSessionHasErrors('terms');
        $this->assertGuest();

        $this->post(route('register.store'), $payload + ['terms' => '1']);
        $this->assertAuthenticated();
        $this->assertNotNull(User::where('email', 'test@example.com')->value('terms_accepted_at'));
    }
}
