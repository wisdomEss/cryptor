<?php

namespace Tests\Feature;

use App\Models\KeyPair;
use App\Models\Signature;
use App\Models\SignatureVerification;
use App\Models\User;
use App\Services\Crypto\CertificateAuthority;
use App\Services\Crypto\CmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function signDocument(string $content = 'contenu confidentiel'): array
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

        return [$user, $key, Signature::firstOrFail()];
    }

    public function test_anyone_can_verify_a_signed_document_by_upload(): void
    {
        $this->signDocument('contenu confidentiel');

        $response = $this->postJson(route('api.public.verify'), [
            'file' => UploadedFile::fake()->createWithContent('contrat.txt', 'contenu confidentiel'),
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('details.signature_valid', true)
            ->assertJsonPath('details.document_integrity', true)
            ->assertJsonPath('details.file_name', 'contrat.txt');

        $this->assertNotEmpty($response->json('token'));
        $this->assertDatabaseHas('signatures_verifications', ['is_public_verification' => true, 'verifier_id' => null]);
    }

    public function test_public_result_can_be_replayed_with_its_token(): void
    {
        $this->signDocument();

        $token = $this->postJson(route('api.public.verify'), [
            'file' => UploadedFile::fake()->createWithContent('contrat.txt', 'contenu confidentiel'),
        ])->json('token');

        $this->postJson(route('api.public.verify'), ['token' => $token])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('details.document_integrity', true);
    }

    public function test_unknown_token_is_rejected(): void
    {
        $this->postJson(route('api.public.verify'), ['token' => 'inconnu'])
            ->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Invalid verification token.');
    }

    public function test_modified_document_without_signature_file_cannot_be_verified(): void
    {
        $this->signDocument('contenu confidentiel');

        // Résultat normal (et non une panne) : message clair pour le destinataire, pas d'erreur 500.
        $response = $this->postJson(route('api.public.verify'), [
            'file' => UploadedFile::fake()->createWithContent('contrat.txt', 'contenu FALSIFIE'),
        ])->assertStatus(422)->assertJsonPath('success', false)->assertJsonPath('details.signature_valid', false);

        $this->assertStringContainsString('modified since it was signed', $response->json('message'));
        $this->assertStringNotContainsString('Verification error', $response->json('message'));
    }

    public function test_modified_document_with_its_p7s_is_reported_as_modified(): void
    {
        [$user, , $signature] = $this->signDocument('contenu confidentiel');
        $p7s = Storage::disk('local')->get($signature->signature_file_path);

        // Avant : le .p7s n'était cherché que parmi les signatures du même contenu, donc traité
        // en signature « externe » : le résultat affichait « intégrité : intact ».
        $this->postJson(route('api.public.verify'), [
            'file' => UploadedFile::fake()->createWithContent('contrat.txt', 'contenu FALSIFIE'),
            'signature_file' => UploadedFile::fake()->createWithContent('contrat.p7s', $p7s),
        ])->assertJsonPath('success', false)
            ->assertJsonPath('details.document_integrity', false)
            ->assertJsonPath('details.signature_valid', false)
            ->assertJsonPath('details.signer', $user->name)
            ->assertJsonMissingPath('details.external')
            ->assertJsonPath('message', 'The document has been modified and the signature is invalid.');

        // Le document d'origine avec le même .p7s reste, lui, valide.
        $this->postJson(route('api.public.verify'), [
            'file' => UploadedFile::fake()->createWithContent('contrat.txt', 'contenu confidentiel'),
            'signature_file' => UploadedFile::fake()->createWithContent('contrat.p7s', $p7s),
        ])->assertJsonPath('success', true);
    }

    public function test_external_signature_with_public_key_is_verified(): void
    {
        $key = KeyPair::factory()->create();
        openssl_sign('document externe', $raw, $key->private_key, OPENSSL_ALGO_SHA256);

        $signatureFile = UploadedFile::fake()->createWithContent('doc.sig.json', json_encode([
            'signature' => base64_encode($raw),
            'public_key' => $key->public_key,
            'file_hash' => hash('sha256', 'document externe'),
        ]));

        // Mathématiquement correcte, mais la clé publique vient du fichier lui-même : personne
        // ne répond du signataire. Elle n'est donc pas déclarée valide.
        $this->postJson(route('api.public.verify'), [
            'file' => UploadedFile::fake()->createWithContent('doc.txt', 'document externe'),
            'signature_file' => $signatureFile,
        ])->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('details.signature_valid', true)
            ->assertJsonPath('details.document_integrity', true)
            ->assertJsonPath('details.signature_status', 'untrusted');
    }

    public function test_a_forged_external_signature_cannot_claim_a_signer(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $content = 'Ordre de virement';
        $message = "The signature matches the document, but its signer cannot be confirmed: the certificate was not issued by this platform's authority. The name it shows may be false.";

        // Format JSON : clé publique et nom fournis par le fraudeur.
        openssl_sign($content, $raw, $key, OPENSSL_ALGO_SHA256);
        $this->postJson(route('api.public.verify'), [
            'file' => UploadedFile::fake()->createWithContent('ordre.txt', $content),
            'signature_file' => UploadedFile::fake()->createWithContent('sig.json', json_encode([
                'signature' => base64_encode($raw),
                'public_key' => openssl_pkey_get_details($key)['key'],
                'signer' => 'Directeur général',
                'timestamp' => '2026-01-01T00:00:00Z',
            ])),
        ])->assertJsonPath('success', false)
            ->assertJsonPath('message', $message)
            ->assertJsonPath('details.signer', 'Directeur général (unconfirmed)')
            ->assertJsonPath('details.signed_at', null);

        // CMS avec un certificat auto-signé au nom de quelqu'un d'autre.
        $certificate = openssl_csr_sign(openssl_csr_new(['commonName' => 'Directeur général'], $key), null, $key, 365);
        openssl_x509_export($certificate, $certificatePem);
        $in = tempnam(sys_get_temp_dir(), 'doc');
        $out = tempnam(sys_get_temp_dir(), 'p7s');
        file_put_contents($in, $content);
        openssl_cms_sign($in, $out, $certificatePem, $key, [], OPENSSL_CMS_DETACHED | OPENSSL_CMS_BINARY, OPENSSL_ENCODING_PEM);

        $this->postJson(route('api.public.verify'), [
            'file' => UploadedFile::fake()->createWithContent('ordre.txt', $content),
            'signature_file' => UploadedFile::fake()->createWithContent('sig.p7s', (string) file_get_contents($out)),
        ])->assertJsonPath('success', false)
            ->assertJsonPath('details.certificate_trust', 'self_signed')
            ->assertJsonPath('details.signature_status', 'untrusted')
            ->assertJsonPath('details.signer', 'Directeur général (unconfirmed)');

        @unlink($in);
        @unlink($out);
    }

    public function test_external_signature_fails_when_document_differs(): void
    {
        $key = KeyPair::factory()->create();
        openssl_sign('document externe', $raw, $key->private_key, OPENSSL_ALGO_SHA256);

        $signatureFile = UploadedFile::fake()->createWithContent('doc.sig.json', json_encode([
            'signature' => base64_encode($raw),
            'public_key' => $key->public_key,
        ]));

        $this->postJson(route('api.public.verify'), [
            'file' => UploadedFile::fake()->createWithContent('doc.txt', 'document MODIFIE'),
            'signature_file' => $signatureFile,
        ])->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('details.signature_valid', false);
    }

    public function test_authenticated_external_verification_uses_the_same_logic(): void
    {
        $user = User::factory()->create();
        $key = KeyPair::factory()->create();
        openssl_sign('document externe', $raw, $key->private_key, OPENSSL_ALGO_SHA256);

        $this->actingAs($user)->post(route('verifications.store'), [
            'file' => UploadedFile::fake()->createWithContent('doc.txt', 'document externe'),
            'signature_file' => UploadedFile::fake()->createWithContent('doc.sig.json', json_encode([
                'signature' => base64_encode($raw),
                'public_key' => $key->public_key,
            ])),
        ])->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('verificationResult.success', false)
                ->where('verificationResult.details.signature_status', 'untrusted'));

        $this->assertDatabaseHas('signatures_verifications', [
            'verification_type' => 'external',
            'verifier_id' => $user->id,
            'is_public_verification' => false,
        ]);
    }

    private function externalCms(KeyPair $key, string $content, bool $der = true): string
    {
        $file = tempnam(sys_get_temp_dir(), 'doc');
        file_put_contents($file, $content);
        $cms = new CmsService;
        $pem = $cms->sign($file, $key->certificate_data, $key->private_key);
        @unlink($file);

        return $der ? $cms->pemToDer($pem) : $pem;
    }

    public function test_external_cms_signature_is_verified_with_its_embedded_certificate(): void
    {
        // Certificat émis par l'AC de la plateforme : le signataire est confirmé.
        $key = KeyPair::factory()->create();
        $authority = app(CertificateAuthority::class);
        $key->certificate_data = $authority->issue($key->private_key, $authority->subjectFor('Test Signer'), 30)['certificate'];

        foreach ([true, false] as $der) {
            $this->postJson(route('api.public.verify'), [
                'file' => UploadedFile::fake()->createWithContent('doc.txt', 'document CMS'),
                'signature_file' => UploadedFile::fake()->createWithContent('doc.p7s', $this->externalCms($key, 'document CMS', $der)),
            ])->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('details.certificate_trust', 'trusted')
                ->assertJsonPath('details.signer', 'Test Signer');
        }
    }

    public function test_external_cms_signature_with_a_self_signed_certificate_is_not_confirmed(): void
    {
        $key = KeyPair::factory()->create();

        $this->postJson(route('api.public.verify'), [
            'file' => UploadedFile::fake()->createWithContent('doc.txt', 'document CMS'),
            'signature_file' => UploadedFile::fake()->createWithContent('doc.p7s', $this->externalCms($key, 'document CMS')),
        ])->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('details.signature_valid', true)
            ->assertJsonPath('details.signature_status', 'untrusted')
            ->assertJsonPath('details.signer', 'Test Signer (unconfirmed)');
    }

    public function test_external_cms_signature_fails_when_the_document_was_modified(): void
    {
        $key = KeyPair::factory()->create();

        $this->postJson(route('api.public.verify'), [
            'file' => UploadedFile::fake()->createWithContent('doc.txt', 'document MODIFIE'),
            'signature_file' => UploadedFile::fake()->createWithContent('doc.p7s', $this->externalCms($key, 'document CMS')),
        ])->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('details.signature_valid', false)
            ->assertJsonPath('details.signer', 'Test Signer (unconfirmed)');
    }

    /** Chemin de production complet : clé générée par l'application, signature, vérification publique. */
    #[DataProvider('generatedKeys')]
    public function test_full_flow_with_keys_generated_by_the_application(array $keyParams): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $this->actingAs($user)->post(route('keys.store'), ['key_name' => 'Clé test'] + $keyParams)
            ->assertRedirect(route('keys.index'));

        $key = KeyPair::firstOrFail();

        $this->post(route('signatures.store'), [
            'file' => UploadedFile::fake()->createWithContent('contrat.txt', 'accord signé'),
            'key_pair_id' => $key->id,
            'signature_format' => 'cms',
            'expires_in_days' => 0,
        ])->assertRedirect();

        auth()->logout();

        $this->postJson(route('api.public.verify'), [
            'file' => UploadedFile::fake()->createWithContent('contrat.txt', 'accord signé'),
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('details.signature_valid', true);
    }

    public static function generatedKeys(): array
    {
        return [
            'rsa 2048' => [['algorithm' => 'rsa', 'key_size' => 2048]],
            'ecdsa p-256' => [['algorithm' => 'ecdsa']],
        ];
    }

    // ------------------------------------------------- lien de partage, sans compte

    public function test_a_share_link_opens_the_public_page_with_the_token_for_a_visitor_without_account(): void
    {
        $token = str_repeat('ab12', 16);

        $this->assertGuest();
        $this->get(route('verifications.public', ['token' => $token]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('publicVerifications/Index')
                ->where('initialToken', $token));
    }

    public function test_the_page_without_a_token_has_nothing_to_verify(): void
    {
        $this->get(route('verifications.public'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('initialToken', null));
    }

    public function test_malformed_tokens_are_never_passed_to_the_page(): void
    {
        foreach (['court', str_repeat('g', 64), str_repeat('a', 63), str_repeat('A', 64), '<script>alert(1)</script>', str_repeat('a', 65)] as $bad) {
            $this->get(route('verifications.public', ['token' => $bad]))
                ->assertOk()
                ->assertInertia(fn ($page) => $page->where('initialToken', null));
        }

        // Tableau au lieu d'une chaîne : ignoré sans erreur.
        $this->get('/verifications/public?token[]=x')->assertOk();
    }

    public function test_the_old_malformed_link_format_still_works(): void
    {
        // Les pages connectées généraient autrefois /verifications/public?<token>=
        $token = str_repeat('cd34', 16);

        $this->get('/verifications/public?'.$token.'=')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('initialToken', $token));
    }

    public function test_a_visitor_can_verify_from_a_shared_link_end_to_end(): void
    {
        $this->signDocument('contrat à partager');
        $token = $this->postJson(route('api.public.verify'), [
            'file' => UploadedFile::fake()->createWithContent('contrat.txt', 'contrat à partager'),
        ])->json('token');

        // Le destinataire n'a pas de compte : il ouvre le lien, la page donne le token, l'API répond.
        $this->assertGuest();
        $this->get(route('verifications.public', ['token' => $token]))->assertInertia(fn ($page) => $page->where('initialToken', $token));

        $this->postJson(route('api.public.verify'), ['token' => $token])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('details.file_name', 'contrat.txt');
    }

    public function test_replaying_a_token_does_not_rewrite_the_original_audit_record(): void
    {
        $this->signDocument('contenu');
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->withHeader('User-Agent', 'VerificateurOrigine')
            ->postJson(route('api.public.verify'), ['file' => UploadedFile::fake()->createWithContent('a.txt', 'contenu')]);

        $verification = SignatureVerification::whereNotNull('verification_token')->latest('id')->firstOrFail();
        $this->assertSame('198.51.100.7', $verification->verifier_ip);

        // Un inconnu rejoue le token depuis une autre adresse.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])
            ->withHeader('User-Agent', 'Curieux')
            ->postJson(route('api.public.verify'), ['token' => $verification->verification_token])
            ->assertOk()
            ->assertJsonPath('success', true);

        $fresh = $verification->fresh();
        $this->assertSame('198.51.100.7', $fresh->verifier_ip);
        $this->assertSame('VerificateurOrigine', $fresh->verifier_user_agent);
    }

    public function test_a_revoked_signature_is_never_reported_valid_by_upload_or_by_token(): void
    {
        [$user, , $signature] = $this->signDocument('contrat révoqué');

        // Vérifiée une première fois quand elle est encore valide : le token sera rejoué après.
        $token = $this->postJson(route('api.public.verify'), [
            'file' => UploadedFile::fake()->createWithContent('contrat.txt', 'contrat révoqué'),
        ])->assertJsonPath('success', true)->json('token');

        // Révocation par le signataire, par la route réelle.
        $this->actingAs($user)->post(route('signatures.revoke', $signature), ['revocation_reason' => 'erreur de destinataire']);
        auth()->logout();
        $this->assertNotNull($signature->fresh()->revoked_at);

        $expected = 'This signature has been revoked by its signer: it must no longer be trusted.';

        // Par fichier : invalide et révoquée, mais le document, lui, n'a pas été modifié.
        $this->postJson(route('api.public.verify'), [
            'file' => UploadedFile::fake()->createWithContent('contrat.txt', 'contrat révoqué'),
        ])->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', $expected)
            ->assertJsonPath('details.signature_valid', false)
            ->assertJsonPath('details.signature_status', 'revoked')
            ->assertJsonPath('details.document_integrity', true)
            ->assertJsonMissing(['erreur de destinataire']);

        // Par token (lien partagé avant la révocation) : même verdict.
        $this->postJson(route('api.public.verify'), ['token' => $token])
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', $expected)
            ->assertJsonPath('details.signature_status', 'revoked')
            ->assertJsonPath('details.document_integrity', true);

        // Page connectée de vérification : même service, même verdict.
        $this->actingAs($user)->post(route('verifications.store'), [
            'file' => UploadedFile::fake()->createWithContent('contrat.txt', 'contrat révoqué'),
        ])->assertInertia(fn ($page) => $page
            ->where('verificationResult.success', false)
            ->where('verificationResult.details.signature_status', 'revoked'));
    }

    public function test_an_expired_signature_is_reported_as_expired(): void
    {
        [, , $signature] = $this->signDocument('contrat expiré');
        $signature->file->update(['expires_at' => now()->subDay()]);

        $this->postJson(route('api.public.verify'), [
            'file' => UploadedFile::fake()->createWithContent('contrat.txt', 'contrat expiré'),
        ])->assertJsonPath('success', false)
            ->assertJsonPath('message', 'This signature has expired: it is no longer valid.')
            ->assertJsonPath('details.signature_status', 'expired')
            ->assertJsonPath('details.document_integrity', true);
    }

    public function test_a_valid_signature_reports_its_status(): void
    {
        $this->signDocument('contrat valide');

        $this->postJson(route('api.public.verify'), [
            'file' => UploadedFile::fake()->createWithContent('contrat.txt', 'contrat valide'),
        ])->assertJsonPath('success', true)->assertJsonPath('details.signature_status', 'valid');
    }
}
