<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Les coordonnées de contact viennent de la configuration de chaque instance : un clone
 * du projet n'affiche aucune coordonnée tant qu'il n'a pas renseigné les siennes.
 */
class PublicContactTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_contact_is_shown_by_default(): void
    {
        config(['cryptor.contact.email' => '', 'cryptor.contact.location' => '']);

        $this->get('/')->assertOk()
            ->assertInertia(fn ($page) => $page->component('Welcome')->where('contact', null));

        $this->get('/verifications/public')->assertOk()
            ->assertInertia(fn ($page) => $page->where('contact', null));
    }

    public function test_configured_contact_is_shown_on_public_pages(): void
    {
        config(['cryptor.contact.email' => 'contact@example.org', 'cryptor.contact.location' => ' Lyon, France ']);

        $expected = ['email' => 'contact@example.org', 'location' => 'Lyon, France'];

        $this->get('/')->assertInertia(fn ($page) => $page->where('contact', $expected));
        $this->get('/verifications/public')->assertInertia(fn ($page) => $page->where('contact', $expected));
    }

    public function test_location_is_optional(): void
    {
        config(['cryptor.contact.email' => 'contact@example.org', 'cryptor.contact.location' => '']);

        $this->get('/')->assertInertia(fn ($page) => $page->where('contact.location', null));
    }

    public function test_an_invalid_address_hides_the_section(): void
    {
        // Une valeur mal saisie ne doit pas produire un lien mailto: cassé ou détourné.
        config(['cryptor.contact.email' => 'pas-une-adresse"onclick=alert(1)']);

        $this->get('/')->assertInertia(fn ($page) => $page->where('contact', null));
    }

    public function test_signed_in_pages_get_the_same_contact_for_the_sidebar_link(): void
    {
        config(['cryptor.contact.email' => 'contact@example.org']);

        $this->actingAs(User::factory()->create())->get('/dashboard')
            ->assertInertia(fn ($page) => $page->where('contact.email', 'contact@example.org'));
    }
}
