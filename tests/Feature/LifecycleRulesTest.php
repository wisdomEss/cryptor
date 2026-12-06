<?php

namespace Tests\Feature;

use App\Models\KeyPair;
use App\Models\Signature;
use App\Models\SignatureVerification;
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
            'key_name' => $name, 'algorithm' => 'rsa', 'key_size' => '2048', 'valid_days' => 365,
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

    private function p7s(Signature $signature): string
    {
        return $this->actingAs($this->user)->get(route('signatures.download', $signature))->streamedContent();
    }

    public function test_the_same_content_signed_twice_is_judged_on_every_signature(): void
    {
        $key = $this->newKey();
        $first = $this->sign($key, 'contrat H');
        $second = $this->sign($key, 'contrat H');

        // La première est révoquée : la plus récente encore valide répond, et le nombre est signalé.
        $this->actingAs($this->user)->post(route('signatures.revoke', $first), ['revocation_reason' => 'erreur']);

        $this->verifyPublicly('contrat H')
            ->assertJsonPath('success', true)
            ->assertJsonPath('details.signatures_found', 2);

        // La seconde révoquée aussi : la plus récente répond, révoquée.
        $this->actingAs($this->user)->post(route('signatures.revoke', $second), ['revocation_reason' => 'erreur']);
        $this->verifyPublicly('contrat H')->assertJsonPath('details.signature_status', 'revoked');
    }

    public function test_the_provided_signature_file_is_the_one_verified(): void
    {
        // Deux clés : avec la même clé dans la même seconde, OpenSSL produit un .p7s identique.
        $first = $this->sign($this->newKey('A'), 'contrat I');
        $second = $this->sign($this->newKey('B'), 'contrat I');
        $firstP7s = $this->p7s($first);
        $secondP7s = $this->p7s($second);
        $this->actingAs($this->user)->post(route('signatures.revoke', $first), ['revocation_reason' => 'erreur']);

        // Avant : le .p7s fourni était ignoré, la dernière signature enregistrée répondait à sa place.
        $this->verifyPublicly('contrat I', $firstP7s)
            ->assertJsonPath('success', false)
            ->assertJsonPath('details.signature_status', 'revoked');

        $token = $this->verifyPublicly('contrat I', $secondP7s)
            ->assertJsonPath('success', true)
            ->assertJsonPath('details.signature_status', 'valid')
            ->json('token');

        $this->assertSame($second->id, SignatureVerification::where('verification_token', $token)->value('signature_id'));
    }

    public function test_a_signature_file_from_another_document_is_not_mistaken_for_a_stored_one(): void
    {
        $key = $this->newKey();
        $this->sign($key, 'contrat J');
        $other = $this->p7s($this->sign($key, 'autre document'));

        // Contenu connu, mais le .p7s n'est pas l'une de ses signatures : vérifié tel quel, il échoue.
        $this->verifyPublicly('contrat J', $other)
            ->assertJsonPath('success', false)
            ->assertJsonPath('details.signature_valid', false);
    }

    public function test_deleting_a_signature_keeps_its_audit_trail(): void
    {
        $signature = $this->sign($this->newKey(), 'contrat K');
        $token = $this->verifyPublicly('contrat K')->assertJsonPath('success', true)->json('token');
        $journal = SignatureVerification::where('signature_id', $signature->id)->count();

        $this->actingAs($this->user)->delete(route('signatures.destroy', $signature))->assertRedirect();

        // Avant : le journal de la signature était effacé avec elle.
        $this->assertSoftDeleted($signature);
        $this->assertSame($journal + 1, SignatureVerification::where('signature_id', $signature->id)->count());

        // L'historique du signataire montre toujours ces vérifications.
        $this->actingAs($this->user)->get(route('verifications.index'))
            ->assertInertia(fn ($page) => $page->where('pagination.total', $journal + 1));

        // Le lien partagé dit que la signature a été supprimée, au lieu de « jeton inconnu ».
        auth()->logout();
        $this->postJson(route('api.public.verify'), ['token' => $token])
            ->assertJsonPath('success', false)
            ->assertJsonPath('details.signature_status', 'deleted')
            ->assertJsonPath('message', 'This signature has been deleted by its signer: it can no longer be confirmed by this platform.');

        // Le document n'est plus connu : sans .p7s, il est inconnu.
        $this->verifyPublicly('contrat K')->assertStatus(422);
    }

    public function test_a_key_whose_signature_was_deleted_still_cannot_be_deleted(): void
    {
        $this->newKey('par défaut');
        $key = $this->newKey('utilisée');
        $signature = $this->sign($key, 'contrat L');
        $this->actingAs($this->user)->delete(route('signatures.destroy', $signature));

        $this->actingAs($this->user)->delete(route('keys.destroy', $key))
            ->assertSessionHas('error');
        $this->assertTrue(KeyPair::whereKey($key->id)->exists());
    }

    private function backup(KeyPair $key): string
    {
        return $this->actingAs($this->user)->post(route('keys.export.backup', $key->id), [
            'password' => 'password',
            'passphrase' => 'une phrase secrète',
            'passphrase_confirmation' => 'une phrase secrète',
        ])->getContent();
    }

    private function import(User $into, string $p12)
    {
        return $this->actingAs($into)->post(route('keys.import'), [
            'file' => UploadedFile::fake()->createWithContent('cle.p12', $p12),
            'passphrase' => 'une phrase secrète',
            'key_name' => 'importée',
        ]);
    }

    public function test_a_revoked_key_cannot_be_brought_back_by_importing_its_backup(): void
    {
        $this->newKey('par défaut');
        $key = $this->newKey('volée');
        $p12 = $this->backup($key);
        $this->actingAs($this->user)->post(route('keys.revoke', $key), ['reason' => 'volée']);

        // Avant : le voleur importait la sauvegarde dans son compte, signait, et ses
        // documents étaient déclarés valides.
        $thief = User::factory()->create();
        $this->import($thief, $p12)->assertSessionHasErrors(['file' => 'This key has been revoked: it can no longer be imported.']);
        $this->assertFalse(KeyPair::where('user_id', $thief->id)->exists());

        // Même son propriétaire ne peut pas la ressusciter.
        $this->import($this->user, $p12)->assertSessionHasErrors(['file' => 'This key has been revoked: it can no longer be imported.']);
    }

    public function test_a_key_cannot_be_imported_into_a_second_account(): void
    {
        $key = $this->newKey();
        $p12 = $this->backup($key);

        $this->import(User::factory()->create(), $p12)
            ->assertSessionHasErrors(['file' => 'This key is already registered to another account.']);
    }

    public function test_a_certificate_on_the_revocation_list_invalidates_signatures_whatever_the_key_flag(): void
    {
        $key = $this->newKey();
        $this->sign($key, 'contrat M');
        app(CertificateAuthority::class)->recordRevocation($key->certificate_data);

        $this->verifyPublicly('contrat M')
            ->assertJsonPath('success', false)
            ->assertJsonPath('details.signature_status', 'key_revoked');
    }

    public function test_deleting_an_account_revokes_its_keys_and_removes_its_files(): void
    {
        $default = $this->newKey('par défaut');
        $default->update(['is_default' => true]);
        $key = $this->newKey('autre');
        $signature = $this->sign($key, 'contrat N');
        $p7s = $this->p7s($signature);
        $p12 = $this->backup($default);
        $files = [$signature->file->getRawOriginal('file_path'), $signature->signature_file_path];
        $authority = app(CertificateAuthority::class);

        $this->actingAs($this->user)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');
        $this->assertFalse(User::whereKey($this->user->id)->exists());

        // Toutes les clés sont révoquées, y compris la clé par défaut, et publiées comme telles.
        foreach ([$default, $key] as $k) {
            $this->assertTrue($k->fresh()->is_revoked);
            $this->assertArrayHasKey($authority->serialOf($k->certificate_data), $authority->revokedSerials());
        }

        // Ses signatures ne sont plus confirmées, par le document ou par le .p7s.
        $this->verifyPublicly('contrat N', $p7s)->assertJsonPath('details.signature_status', 'key_revoked');

        // Sa sauvegarde ne permet pas de signer à sa place ailleurs.
        $this->import(User::factory()->create(), $p12)
            ->assertSessionHasErrors(['file' => 'This key has been revoked: it can no longer be imported.']);

        // Ses fichiers ne restent pas sur le disque.
        foreach ($files as $path) {
            Storage::disk('local')->assertMissing($path);
        }
    }

    public function test_revocations_survive_the_permanent_removal_of_an_account(): void
    {
        $key = $this->newKey();
        $serial = app(CertificateAuthority::class)->serialOf($key->certificate_data);

        $this->user->forceDelete(); // clés effacées en cascade par la base

        $this->assertFalse(KeyPair::whereKey($key->id)->exists());
        CertificateAuthority::forgetRevocationCache();
        $this->assertArrayHasKey($serial, app(CertificateAuthority::class)->revokedSerials());
    }

    public function test_an_expired_signature_or_one_from_a_revoked_key_cannot_be_validated(): void
    {
        $this->newKey('par défaut');
        $key = $this->newKey('révoquée');
        $signature = $this->sign($key, 'contrat O');
        $this->actingAs($this->user)->post(route('keys.revoke', $key), ['reason' => 'perdue']);

        $this->actingAs($this->user)->patch(route('signatures.validate', $signature))
            ->assertSessionHasErrors(['error' => 'The key that made this signature has been revoked: it cannot be validated.']);

        $expired = $this->sign($this->newKey('autre'), 'contrat P');
        $expired->file->forceFill(['expires_at' => now()->subDay()])->save();

        $this->actingAs($this->user)->patch(route('signatures.validate', $expired))
            ->assertSessionHasErrors(['error' => 'This signature has expired: it cannot be validated.']);
    }

    public function test_the_first_key_becomes_the_default_key(): void
    {
        $first = $this->newKey('première');
        $second = $this->newKey('seconde');

        $this->assertTrue($first->is_default);
        $this->assertFalse($second->is_default);
    }
}
