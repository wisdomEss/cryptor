<?php

namespace Tests\Feature;

use App\Models\KeyPair;
use App\Models\Signature;
use App\Models\SignatureVerification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Correctifs de l'audit du 2026-11-14 : état du compte à la connexion, révocation
 * irréversible d'une signature, vérification publique réellement recalculée, et
 * données partagées à chaque page.
 */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    // ------------------------------------------------------- état du compte

    public function test_active_account_can_log_in(): void
    {
        $user = User::factory()->create();

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect();

        $this->assertAuthenticatedAs($user);
    }

    public function test_disabled_account_cannot_log_in(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_locked_account_cannot_log_in(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['account_locked_until' => now()->addHour()])->save();

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_wrong_password_still_fails_without_revealing_the_account_state(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'mauvais'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    // -------------------------------------------- révocation d'une signature

    public function test_revoked_signature_cannot_be_revived(): void
    {
        [$user, $signature] = $this->signDocument();

        $this->actingAs($user)
            ->post(route('signatures.revoke', $signature->id), ['revocation_reason' => 'clé compromise'])
            ->assertRedirect();

        // Plus aucune route ne peut remettre une signature révoquée à « valide ».
        $this->actingAs($user)
            ->patch('/signatures/'.$signature->id.'/validate')
            ->assertNotFound();
        $this->actingAs($user)
            ->post(route('signatures.revoke', $signature->id), ['revocation_reason' => 'encore'])
            ->assertSessionHasErrors('error');

        $signature->refresh();
        $this->assertSame('revoked', $signature->validation_status);
        $this->assertFalse((bool) $signature->is_valid);
    }

    // --------------------------------------- vérification publique par token

    public function test_token_replay_reports_a_document_tampered_with_after_signing(): void
    {
        [, $signature] = $this->signDocument();

        $token = $this->postJson(route('api.public.verify'), [
            'file' => UploadedFile::fake()->createWithContent('contrat.txt', 'contenu'),
        ])->json('token');

        // Le document conservé est remplacé après coup (disque compromis, altération).
        Storage::disk('local')->put($signature->file->getRawOriginal('file_path'), 'contenu falsifié');

        $this->postJson(route('api.public.verify'), ['token' => $token])
            ->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('details.document_integrity', false);
    }

    public function test_token_replay_reports_a_revoked_signature_as_invalid(): void
    {
        [$user, $signature] = $this->signDocument();

        $token = $this->postJson(route('api.public.verify'), [
            'file' => UploadedFile::fake()->createWithContent('contrat.txt', 'contenu'),
        ])->json('token');

        $this->actingAs($user)
            ->post(route('signatures.revoke', $signature->id), ['revocation_reason' => 'erreur'])
            ->assertRedirect();

        auth()->logout();

        $this->postJson(route('api.public.verify'), ['token' => $token])
            ->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('details.signature_valid', false);
    }

    // ------------------------------------------------- données partagées

    public function test_shared_user_props_stay_minimal(): void
    {
        $user = User::factory()->create(['phone_number' => '+33600000000', 'role' => 'admin']);

        $response = $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $shared = $response->viewData('page')['props']['auth']['user'];

        $this->assertSame(
            ['id', 'name', 'email', 'email_verified_at', 'two_factor_enabled'],
            array_keys($shared)
        );
    }

    public function test_verification_detail_does_not_expose_account_internals(): void
    {
        $owner = User::factory()->create([
            'phone_number' => '+33600000000',
            'role' => 'admin',
            'failed_login_attempts' => 7,
        ]);

        $signature = Signature::factory()->for($owner, 'signer')->create();
        $verification = SignatureVerification::factory()->for($signature)->create([
            'verifier_id' => $owner->id,
        ]);

        $response = $this->actingAs($owner)
            ->get(route('verifications.show', $verification->id))
            ->assertOk();

        $payload = json_encode($response->viewData('page')['props']['verification']);

        foreach (['phone_number', 'failed_login_attempts', 'account_locked_until', 'preferences', 'file_path'] as $leak) {
            $this->assertStringNotContainsString($leak, (string) $payload, "La page expose « {$leak} ».");
        }

        $this->assertSame(
            ['id', 'name', 'email'],
            array_keys($response->viewData('page')['props']['verification']['signature']['signer'])
        );
    }

    public function test_verify_button_rechecks_the_stored_signature(): void
    {
        // Le bouton « Vérifier » d'une signature ouvrait une page vide (signature_id ignoré).
        [$user, $signature] = $this->signDocument();
        $journal = SignatureVerification::count();
        $url = route('verifications.create', ['signature_id' => $signature->id]);

        $check = $this->actingAs($user)->get($url)->assertOk()->viewData('page')['props']['signatureCheck'];
        $this->assertTrue($check['success']);
        $this->assertTrue($check['details']['document_integrity']);
        $this->assertSame('contrat.txt', $check['details']['file_name']);

        // Document altéré sur le disque : le recontrôle le voit.
        Storage::disk('local')->put($signature->file->getRawOriginal('file_path'), 'contenu modifié');
        $check = $this->actingAs($user)->get($url)->viewData('page')['props']['signatureCheck'];
        $this->assertFalse($check['success']);
        $this->assertFalse($check['details']['document_integrity']);

        // Document plus conservé : « non vérifiable », jamais « document modifié ».
        Storage::disk('local')->delete($signature->file->getRawOriginal('file_path'));
        $check = $this->actingAs($user)->get($url)->viewData('page')['props']['signatureCheck'];
        $this->assertFalse($check['details']['document_checked']);
        $this->assertStringContainsString('no longer stores the document', $check['message']);

        // Simple lecture : rien au journal. La signature d'un autre : 404.
        $this->assertSame($journal, SignatureVerification::count());
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        $this->actingAs($user)->get(route('verifications.create'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('signatureCheck', null));
    }

    /** @return array{0: User, 1: Signature} */
    private function signDocument(string $content = 'contenu'): array
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $key = KeyPair::factory()->for($user)->create();

        $this->actingAs($user)->post(route('signatures.store'), [
            'file' => UploadedFile::fake()->createWithContent('contrat.txt', $content),
            'key_pair_id' => $key->id,
            'signature_format' => 'cms',
            'expires_in_days' => 0,
        ])->assertRedirect();

        auth()->logout();

        return [$user, Signature::firstOrFail()];
    }

    public function test_sensitive_forms_are_rate_limited(): void
    {
        // Demande de réinitialisation : sans limite, n'importe qui pouvait faire envoyer des
        // e-mails en boucle (et créer des comptes à la chaîne).
        for ($i = 0; $i < 5; $i++) {
            $this->post('/forgot-password', ['email' => "personne{$i}@example.com"])->assertStatus(302);
        }
        $this->post('/forgot-password', ['email' => 'encore@example.com'])->assertStatus(429);

        // Essais de mot de passe par la suppression du compte.
        $user = User::factory()->create();
        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($user)->delete('/settings/profile', ['password' => 'mauvais'])->assertStatus(302);
        }
        $this->actingAs($user)->delete('/settings/profile', ['password' => 'password'])->assertStatus(429);
        $this->assertNotSoftDeleted($user);
    }

    public function test_private_storage_is_never_served_over_http(): void
    {
        $this->get('/storage/pki/ca.key')->assertNotFound();
        $this->put('/storage/signatures/x.txt')->assertStatus(404);
    }

    public function test_another_verifier_does_not_see_the_signer_private_details(): void
    {
        Storage::fake('local');
        $signer = User::factory()->create();
        $this->actingAs($signer)->post(route('keys.store'), ['key_name' => 'k', 'algorithm' => 'ecdsa']);
        $this->actingAs($signer)->post(route('signatures.store'), [
            'file' => UploadedFile::fake()->createWithContent('contrat.txt', 'contrat Q'),
            'key_pair_id' => KeyPair::where('user_id', $signer->id)->value('id'),
            'signature_format' => 'cms',
            'expires_in_days' => 0,
        ]);
        Signature::query()->update(['signing_ip' => '203.0.113.7', 'revocation_reason' => 'motif privé']);

        $other = User::factory()->create();
        $id = $this->actingAs($other)->post(route('verifications.store'), [
            'file' => UploadedFile::fake()->createWithContent('contrat.txt', 'contrat Q'),
        ])->viewData('page')['props']['verificationResult']['id'];

        $this->actingAs($other)->get(route('verifications.show', $id))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('verification.signature.signing_ip', null)
                ->where('verification.signature.signing_device_info', null)
                ->where('verification.signature.revocation_reason', null));

        $this->actingAs($signer)->get(route('verifications.show', $id))->assertOk()
            ->assertInertia(fn ($page) => $page->where('verification.signature.signing_ip', '203.0.113.7'));
    }
}
