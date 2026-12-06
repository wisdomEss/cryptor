<?php

namespace Tests\Feature;

use App\Models\KeyPair;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Messages produits par Laravel lui-même (validation, connexion, e-mails) dans la langue de l'utilisateur.
 */
class TranslatedMessagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_validation_messages_and_field_names_are_translated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->withUnencryptedCookie('locale', 'fr')
            ->from('/keys/create')
            ->post('/keys', ['algorithm' => 'rsa', 'key_size' => '2048'])
            ->assertSessionHasErrors(['key_name' => 'Le champ nom de la clé est obligatoire.']);

        $this->actingAs($user)->withUnencryptedCookie('locale', 'en')
            ->from('/keys/create')
            ->post('/keys', ['algorithm' => 'rsa', 'key_size' => '2048'])
            ->assertSessionHasErrors(['key_name' => 'The key name field is required.']);
    }

    public function test_failed_login_is_explained_in_french(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);

        $this->from('/login')->post('/login', [
            'email' => 'ada@example.com',
            'password' => 'wrong-password',
        ], ['Accept-Language' => 'fr-FR'])
            ->assertSessionHasErrors(['email' => 'Ces identifiants ne correspondent à aucun compte.']);
    }

    public function test_disabled_account_message_is_translated(): void
    {
        User::factory()->create(['email' => 'ada@example.com', 'is_active' => false]);

        $this->from('/login')->post('/login', [
            'email' => 'ada@example.com',
            'password' => 'password',
        ], ['Accept-Language' => 'fr-FR'])
            ->assertSessionHasErrors(['email' => 'Ce compte a été désactivé.']);
    }

    public function test_emails_are_sent_in_the_language_of_the_account(): void
    {
        Notification::fake();

        // La requête est en anglais, mais le compte a choisi le français : l'e-mail suit le compte.
        $user = User::factory()->unverified()->create(['language' => 'fr']);
        app()->setLocale('en');

        $user->sendEmailVerificationNotification();

        Notification::assertSentTo($user, VerifyEmail::class, function ($notification, $channels, $notifiable, $locale) {
            return $locale === 'fr';
        });
    }

    public function test_verification_email_content_is_french(): void
    {
        $user = User::factory()->unverified()->create(['language' => 'fr']);

        app()->setLocale('fr');
        $html = (string) (new VerifyEmail)->toMail($user)->render();

        $this->assertStringContainsString("Confirmer l'adresse e-mail", $html);
        $this->assertStringContainsString('Cliquez sur le bouton ci-dessous pour confirmer votre adresse e-mail.', $html);
        $this->assertStringContainsString('Cordialement,', $html);
        $this->assertStringNotContainsString('Verify Email Address', $html);
    }

    public function test_password_reset_email_content_is_french(): void
    {
        $user = User::factory()->create(['language' => 'fr']);

        app()->setLocale('fr');
        $mail = (new ResetPassword('token'))->toMail($user);
        $html = (string) $mail->render();

        $this->assertSame('Réinitialisation du mot de passe', $mail->subject);
        $this->assertStringContainsString('Ce lien de réinitialisation expirera dans', $html);
    }

    public function test_public_api_answers_in_the_visitor_language(): void
    {
        // L'API publique n'est pas dans le groupe web : elle doit quand même suivre la langue.
        $this->postJson('/api/public/verify', ['token' => 'inconnu'], ['Accept-Language' => 'fr-FR'])
            ->assertJsonPath('message', 'Jeton de vérification invalide.');

        $this->postJson('/api/public/verify', ['token' => 'inconnu'], ['Accept-Language' => 'en-US'])
            ->assertJsonPath('message', 'Invalid verification token.');
    }

    public function test_business_rule_errors_and_flash_messages_are_translated(): void
    {
        $user = User::factory()->create();
        $default = KeyPair::factory()->for($user)->create(['is_default' => true, 'is_active' => true]);
        $other = KeyPair::factory()->for($user)->create(['is_default' => false, 'is_active' => true]);

        // Règle métier (UserFacingException) : la clé par défaut ne se supprime pas.
        $this->actingAs($user)->withUnencryptedCookie('locale', 'fr')
            ->from("/keys/{$default->id}")
            ->delete("/keys/{$default->id}")
            ->assertSessionHas('error', 'Impossible de supprimer la clé par défaut. Définissez d\'abord une autre clé par défaut.');

        // Réussite : message flash.
        $this->actingAs($user)->withUnencryptedCookie('locale', 'fr')
            ->post("/keys/{$other->id}/deactivate")
            ->assertSessionHas('success', 'Clé désactivée.');
    }
}
