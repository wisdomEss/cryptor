<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Langue de l'interface : cookie (choix sur ce navigateur), puis compte, puis navigateur, puis anglais.
 */
class LocaleTest extends TestCase
{
    use RefreshDatabase;

    private function assertLocale(string $expected, $response): void
    {
        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('locale', $expected)
            ->where('locales', ['fr' => 'Français', 'en' => 'English']));

        $this->assertStringContainsString('<html lang="'.$expected.'"', $response->getContent());
    }

    /** @return array<string, array{0: ?string, 1: string}> */
    public static function browserLanguages(): array
    {
        return [
            'français' => ['fr-FR,fr;q=0.9,en;q=0.8', 'fr'],
            'français régional seul' => ['fr-CA', 'fr'],
            'anglais' => ['en-US,en;q=0.9', 'en'],
            'anglais préféré au français' => ['en-GB,en;q=0.9,fr;q=0.5', 'en'],
            'langue non proposée' => ['de-DE,de;q=0.9', 'en'],
            'aucune préférence' => [null, 'en'],
        ];
    }

    #[DataProvider('browserLanguages')]
    public function test_first_visit_follows_the_browser_language(?string $header, string $expected): void
    {
        $headers = $header === null ? [] : ['Accept-Language' => $header];

        $this->assertLocale($expected, $this->get('/', $headers));
    }

    public function test_the_choice_saved_in_the_cookie_wins_over_the_browser(): void
    {
        $response = $this->withUnencryptedCookie('locale', 'en')
            ->get('/', ['Accept-Language' => 'fr-FR,fr;q=0.9']);

        $this->assertLocale('en', $response);
    }

    public function test_an_unknown_cookie_value_is_ignored(): void
    {
        $response = $this->withUnencryptedCookie('locale', '../../etc')
            ->get('/', ['Accept-Language' => 'fr-FR']);

        $this->assertLocale('fr', $response);
    }

    public function test_the_language_saved_on_the_account_wins_over_the_browser(): void
    {
        $user = User::factory()->create(['language' => 'en']);

        $this->assertLocale('en', $this->actingAs($user)->get('/', ['Accept-Language' => 'fr-FR']));
    }

    public function test_an_account_without_a_choice_follows_the_browser(): void
    {
        $user = User::factory()->create(['language' => null]);

        $this->assertLocale('fr', $this->actingAs($user)->get('/', ['Accept-Language' => 'fr-FR']));
    }

    public function test_a_visitor_can_switch_language_without_an_account(): void
    {
        $this->from('/verifications/public')
            ->post('/locale', ['locale' => 'fr'])
            ->assertRedirect('/verifications/public')
            ->assertPlainCookie('locale', 'fr');
    }

    public function test_switching_language_is_saved_on_the_account(): void
    {
        $user = User::factory()->create(['language' => null]);

        $this->actingAs($user)->from('/dashboard')
            ->post('/locale', ['locale' => 'en'])
            ->assertRedirect('/dashboard')
            ->assertPlainCookie('locale', 'en');

        $this->assertSame('en', $user->fresh()->language);
    }

    public function test_an_unsupported_language_is_refused(): void
    {
        $response = $this->from('/')->post('/locale', ['locale' => 'de']);

        $response->assertSessionHasErrors('locale')->assertCookieMissing('locale');
    }

    public function test_a_new_account_keeps_the_language_it_was_created_in(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => '1',
        ], ['Accept-Language' => 'fr-FR']);

        $this->assertSame('fr', User::where('email', 'test@example.com')->value('language'));
    }

    public function test_laravel_translations_use_the_french_file(): void
    {
        app()->setLocale('fr');
        $this->assertSame('Langue', __('Language'));

        app()->setLocale('en');
        $this->assertSame('Language', __('Language'));
    }
}
