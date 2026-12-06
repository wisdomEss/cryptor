<?php

namespace Tests\Feature;

use App\Models\KeyPair;
use App\Models\Signature;
use App\Models\User;
use App\Services\Crypto\CertificateAuthority;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Cycle de vie des clés et des signatures face à la vérification : ce qu'une action de
 * l'utilisateur (désactiver, laisser expirer, révoquer, supprimer) fait aux signatures déjà
 * produites, et ce qu'elle ne doit jamais pouvoir défaire.
 */
class LifecycleRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->user = User::factory()->create();
    }

    /** Clé créée par l'application (certificat émis par l'AC), comme en vrai. */
    private function newKey(string $name = 'clé'): KeyPair
    {
        $this->actingAs($this->user)->post(route('keys.store'), [
            'key_name' => $name, 'algorithm' => 'rsa', 'key_size' => '2048', 'validity_days' => 365,
        ])->assertRedirect();

        return KeyPair::where('user_id', $this->user->id)->latest('id')->firstOrFail();
    }

    private function sign(KeyPair $key, string $content): Signature
    {
        $this->actingAs($this->user)->post(route('signatures.store'), [
            'file' => UploadedFile::fake()->createWithContent('doc.txt', $content),
            'key_pair_id' => $key->id,
            'signature_format' => 'cms',
            'expires_in_days' => 0,
        ])->assertRedirect();

        return Signature::latest('id')->firstOrFail();
    }

    private function verifyPublicly(string $content, ?string $p7s = null)
    {
        auth()->logout();

        return $this->postJson(route('api.public.verify'), array_filter([
            'file' => UploadedFile::fake()->createWithContent('doc.txt', $content),
            'signature_file' => $p7s !== null ? UploadedFile::fake()->createWithContent('doc.p7s', $p7s) : null,
        ]));
    }

    public function test_a_deactivated_key_keeps_its_past_signatures_valid(): void
    {
        $this->newKey('par défaut');
        $key = $this->newKey('secondaire');
        $this->sign($key, 'contrat A');

        $this->actingAs($this->user)->post(route('keys.deactivate', $key))->assertRedirect();
        $this->assertFalse($key->fresh()->is_active);

        // Désactiver = ne plus signer avec, pas renier ce qui a été signé.
        $this->verifyPublicly('contrat A')
            ->assertJsonPath('success', true)
            ->assertJsonPath('details.signature_status', 'valid');
    }

    public function test_an_expired_key_keeps_the_signatures_it_made_while_valid(): void
    {
        $key = $this->newKey();
        $this->sign($key, 'contrat B');
        $key->update(['valid_to' => now()->subDay()]);

        $this->verifyPublicly('contrat B')->assertJsonPath('success', true);
    }

    public function test_revoking_a_key_invalidates_its_signatures_with_a_clear_message(): void
    {
        $this->newKey('par défaut');
        $key = $this->newKey('compromise');
        $this->sign($key, 'contrat C');

        $token = $this->verifyPublicly('contrat C')->assertJsonPath('success', true)->json('token');

        $this->actingAs($this->user)->post(route('keys.revoke', $key), ['reason' => 'volée'])->assertRedirect();

        $message = 'The key that made this signature has been revoked: it must no longer be trusted.';

        $this->verifyPublicly('contrat C')
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', $message)
            ->assertJsonPath('details.signature_status', 'key_revoked')
            ->assertJsonPath('details.document_integrity', true);

        $this->postJson(route('api.public.verify'), ['token' => $token])
            ->assertJsonPath('success', false)
            ->assertJsonPath('details.signature_status', 'key_revoked');
    }

    public function test_an_external_p7s_made_with_a_revoked_key_is_not_valid(): void
    {
        $this->newKey('par défaut');
        $key = $this->newKey('compromise');
        $signature = $this->sign($key, 'contrat D');
        $p7s = $this->actingAs($this->user)->get(route('signatures.download', $signature))->streamedContent();

        // Le document n'est plus connu du système : la vérification passe par le .p7s seul.
        $this->actingAs($this->user)->delete(route('signatures.destroy', $signature))->assertRedirect();
        $this->verifyPublicly('contrat D', $p7s)->assertJsonPath('success', true);

        $this->actingAs($this->user)->post(route('keys.revoke', $key), ['reason' => 'volée']);

        $this->verifyPublicly('contrat D', $p7s)
            ->assertJsonPath('success', false)
            ->assertJsonPath('details.certificate_trust', 'revoked')
            ->assertJsonPath('details.signature_status', 'key_revoked')
            ->assertJsonPath('message', 'The key that made this signature has been revoked: it must no longer be trusted.');
    }

    public function test_a_key_that_has_signed_cannot_be_deleted(): void
    {
        $this->newKey('par défaut');
        $key = $this->newKey('utilisée');
        $this->sign($key, 'contrat E');

        $this->actingAs($this->user)->delete(route('keys.destroy', $key))
            ->assertSessionHas('error', 'This key has signed documents: revoke it instead of deleting it, so that its signatures can still be verified.');

        // Avant : la suppression effaçait en cascade la signature et son historique.
        $this->assertTrue(KeyPair::whereKey($key->id)->exists());
        $this->assertSame(1, Signature::where('key_pair_id', $key->id)->count());
    }

    public function test_a_revoked_key_cannot_be_deleted_and_stays_on_the_revocation_list(): void
    {
        $this->newKey('par défaut');
        $key = $this->newKey('révoquée');
        $serial = app(CertificateAuthority::class)->serialOf($key->certificate_data);
        $this->actingAs($this->user)->post(route('keys.revoke', $key), ['reason' => 'perdue']);

        $this->actingAs($this->user)->delete(route('keys.destroy', $key))
            ->assertSessionHas('error', 'A revoked key cannot be deleted: its revocation must remain published.');

        $published = collect(app(CertificateAuthority::class)->revocationList()['payload']['revoked'])->pluck('serial');
        $this->assertContains($serial, $published);
    }

    public function test_an_unused_key_can_still_be_deleted(): void
    {
        $this->newKey('par défaut');
        $key = $this->newKey('jamais utilisée');

        $this->actingAs($this->user)->delete(route('keys.destroy', $key))->assertRedirect();

        $this->assertFalse(KeyPair::whereKey($key->id)->exists());
    }

    public function test_a_revocation_cannot_be_rewritten(): void
    {
        $signature = $this->sign($this->newKey(), 'contrat F');
        $this->actingAs($this->user)->post(route('signatures.revoke', $signature), ['revocation_reason' => 'erreur']);
        $first = $signature->fresh();

        $this->travel(2)->days();
        $this->actingAs($this->user)->post(route('signatures.revoke', $signature), ['revocation_reason' => 'autre motif'])
            ->assertSessionHasErrors(['error' => 'This signature is already revoked.']);

        $this->assertEquals($first->revoked_at, $signature->fresh()->revoked_at);
        $this->assertSame('erreur', $signature->fresh()->revocation_reason);
    }

    public function test_a_revoked_signature_cannot_be_deleted(): void
    {
        $signature = $this->sign($this->newKey(), 'contrat G');
        $this->actingAs($this->user)->post(route('signatures.revoke', $signature), ['revocation_reason' => 'erreur']);

        $this->actingAs($this->user)->delete(route('signatures.destroy', $signature))
            ->assertSessionHasErrors(['error' => 'A revoked signature cannot be deleted: its revocation must remain verifiable.']);

        $this->assertTrue(Signature::whereKey($signature->id)->exists());
        $this->verifyPublicly('contrat G')->assertJsonPath('details.signature_status', 'revoked');
    }

    public function test_the_edit_form_cannot_bypass_the_default_key_rules(): void
    {
        $default = $this->newKey('par défaut');
        $default->update(['is_default' => true]);
        $other = $this->newKey('secondaire');
        $this->actingAs($this->user)->post(route('keys.deactivate', $other));

        // Désactiver la clé par défaut par le formulaire : refusé comme par l'action dédiée.
        $this->actingAs($this->user)->put(route('keys.update', $default), ['is_active' => false])
            ->assertSessionHas('error', 'Cannot deactivate default key. Set another key as default first.');
        $this->assertTrue($default->fresh()->is_active);

        // Faire d'une clé inactive la clé par défaut : refusé.
        $this->actingAs($this->user)->put(route('keys.update', $other), ['is_default' => true])
            ->assertSessionHas('error', 'Cannot set revoked or inactive key as default.');
        $this->assertFalse($other->fresh()->is_default);

        // Activer et définir par défaut en même temps : autorisé.
        $this->actingAs($this->user)->put(route('keys.update', $other), ['is_default' => true, 'is_active' => true])
            ->assertSessionHas('success');
        $this->assertTrue($other->fresh()->is_default);
        $this->assertFalse($default->fresh()->is_default);
    }
}
