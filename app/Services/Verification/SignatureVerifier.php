<?php

namespace App\Services\Verification;

use App\Exceptions\UserFacingException;
use App\Models\KeyPair;
use App\Models\Signature;
use App\Models\SignatureVerification;
use App\Services\Crypto\CertificateAuthority;
use App\Services\Crypto\CmsService;
use App\Services\Crypto\TimestampAuthority;
use App\Services\Keys\KeyFingerprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Logique de vérification des signatures, partagée par la vérification
 * authentifiée (VerificationController) et publique (PublicSignaturesController).
 *
 * Le service ne produit pas de réponse HTTP : il enregistre la vérification et
 * renvoie des données brutes ; chaque contrôleur les met en forme.
 */
class SignatureVerifier
{
    public function __construct(
        private readonly CmsService $cms = new CmsService,
        private readonly CertificateAuthority $authority = new CertificateAuthority,
        private readonly TimestampAuthority $timestamps = new TimestampAuthority,
    ) {}

    /** Messages utilisateur (texte source anglais, traduit dans la langue de la requête par __()). */
    private const MESSAGES = [
        'authentic' => 'The document is authentic and the signature is valid.',
        'modified_and_invalid' => 'The document has been modified and the signature is invalid.',
        'modified' => 'The document has been modified since it was signed.',
        'invalid' => 'The signature is invalid or has been tampered with.',
        'revoked' => 'This signature has been revoked by its signer: it must no longer be trusted.',
        'key_revoked' => 'The key that made this signature has been revoked: it must no longer be trusted.',
        'expired' => 'This signature has expired: it is no longer valid.',
        'deleted' => 'This signature has been deleted by its signer: it can no longer be confirmed by this platform.',
        'failed' => 'Verification failed.',
        'document_not_stored' => 'The signature is valid, but this platform no longer stores the document: its integrity cannot be checked here. To check it, verify the document itself (with its signature file).',
        'unknown_document' => 'This document is not recognised: it was not signed on this platform, or it has been modified since it was signed. To verify an external signature, attach its signature file (.p7s).',
        'invalid_format' => 'Invalid signature format.',
        'no_public_key' => 'No public key found in the signature.',
        'external_valid' => 'The external signature is valid.',
        'external_invalid' => 'The external signature is invalid.',
        'external_untrusted' => 'The signature matches the document, but its signer cannot be confirmed: the certificate was not issued by this platform\'s authority. The name it shows may be false.',
    ];

    public function text(string $key): string
    {
        return isset(self::MESSAGES[$key]) ? __(self::MESSAGES[$key]) : $key;
    }

    /**
     * Journalise une vérification en **une seule** écriture (le token est généré avant
     * l'insertion, au lieu d'un INSERT suivi d'un UPDATE).
     *
     * Vérification publique : si la même personne vient de demander exactement la même
     * chose (même document, même signature, même résultat) il n'y a rien à ajouter au
     * journal — on renvoie la ligne existante avec son token. Sans cela, n'importe qui
     * pouvait faire grossir indéfiniment la table d'audit depuis un point d'entrée
     * non authentifié.
     */
    private function record(array $attributes, bool $withToken): SignatureVerification
    {
        if (($attributes['is_public_verification'] ?? false) === true) {
            $minutes = (int) config('cryptor.public_verification.dedupe_minutes');

            $existing = $minutes > 0
                ? SignatureVerification::query()
                    ->where('is_public_verification', true)
                    ->where('signature_id', $attributes['signature_id'])
                    ->where('verified_hash', $attributes['verified_hash'])
                    ->where('result', $attributes['result'])
                    ->where('verifier_ip', $attributes['verifier_ip'])
                    ->where('verified_at', '>=', now()->subMinutes($minutes))
                    ->whereNotNull('verification_token')
                    ->latest('verified_at')
                    ->first()
                : null;

            if ($existing) {
                return $existing;
            }
        }

        if ($withToken) {
            $attributes['verification_token'] = bin2hex(random_bytes(32));
        }

        return SignatureVerification::create($attributes);
    }

    /**
     * Message de synthèse d'une vérification de document interne. Une signature révoquée ou
     * expirée l'emporte sur tout le reste : c'est la première chose que le lecteur doit savoir.
     */
    public function message(bool $success, bool $documentIntegrity, bool $signatureValid, ?string $status = null): string
    {
        return $this->text(match (true) {
            $status === 'revoked' => 'revoked',
            $status === 'key_revoked' => 'key_revoked',
            $status === 'expired' => 'expired',
            $status === 'deleted' => 'deleted',
            $success => 'authentic',
            ! $documentIntegrity && ! $signatureValid => 'modified_and_invalid',
            ! $documentIntegrity => 'modified',
            ! $signatureValid => 'invalid',
            default => 'failed',
        });
    }

    /**
     * État de la signature indépendant de la cryptographie : `revoked` (révoquée par le
     * signataire), `key_revoked` (clé révoquée : compromise peut-être, on ne sait pas depuis
     * quand), `expired` (durée de validité choisie à la signature dépassée), `deleted`
     * (supprimée par le signataire : seul le rejeu d'un ancien token la retrouve) ou `valid`.
     * Une signature mathématiquement correcte mais dans l'un de ces états n'est **pas** valide.
     *
     * Une clé simplement désactivée ou arrivée à expiration n'invalide pas les signatures
     * qu'elle a faites quand elle était valide : elle ne peut seulement plus en faire.
     */
    public function signatureStatus(Signature $signature): string
    {
        if ($signature->revoked_at !== null || $signature->validation_status === 'revoked') {
            return 'revoked';
        }

        if ($signature->keyPair?->is_revoked) {
            return 'key_revoked';
        }

        if ($signature->file?->is_expired) {
            return 'expired';
        }

        if ($signature->trashed()) {
            return 'deleted';
        }

        return 'valid';
    }

    /**
     * État de la signature, complété par la liste de révocation de l'AC : un certificat
     * publié comme révoqué rend la signature invalide même si le drapeau de la clé dit le
     * contraire (clé réimportée, ou ligne modifiée à la main).
     */
    private function statusWithTrust(Signature $signature, string $certificateTrust): string
    {
        $status = $this->signatureStatus($signature);

        return $status === 'valid' && $certificateTrust === 'revoked' ? 'key_revoked' : $status;
    }

    /** Signatures en cours d'un contenu (empreinte SHA-256), la plus récente d'abord. */
    private function signaturesOf(string $sha256)
    {
        return Signature::query()
            ->whereHas('file', fn ($q) => $q->withoutTrashed()->where('file_hash', $sha256))
            ->with(['keyPair', 'signer', 'file'])
            ->latest('signed_at')
            ->latest('id');
    }

    /**
     * Signature à vérifier pour un document reçu, ou null s'il faut passer par la
     * vérification externe.
     *
     * - Avec un fichier de signature : c'est **cette** signature-là qui est vérifiée. On la
     *   cherche parmi celles enregistrées pour ce contenu ; si elle n'en fait pas partie
     *   (signée ailleurs, ou supprimée), elle est vérifiée comme signature externe. Avant,
     *   le fichier fourni était ignoré et c'était la dernière signature enregistrée qui
     *   répondait à sa place.
     * - Sans fichier de signature : le même contenu peut avoir été signé plusieurs fois
     *   (par plusieurs personnes, ou par la même). Toutes sont examinées, pas seulement
     *   celles du premier document trouvé ; on retient la plus récente encore valide, sinon
     *   la plus récente (et son état : révoquée, expirée...).
     */
    public function findSignature(string $sha256, ?UploadedFile $signatureFile = null): ?Signature
    {
        if ($signatureFile) {
            $provided = $this->signatureBytes((string) file_get_contents($signatureFile->getRealPath()), stored: false);

            if ($provided === null) {
                return null;
            }

            foreach ($this->signaturesOf($sha256)->lazy(50) as $candidate) {
                $stored = $this->signatureBytes((string) $candidate->signature_value, stored: true);

                if ($stored !== null && hash_equals($stored, $provided)) {
                    return $candidate;
                }
            }

            // Pas parmi les signatures de ce contenu : le document a peut-être été modifié depuis
            // sa signature. Si le .p7s est l'une des nôtres, on la vérifie comme telle (« document
            // modifié »), au lieu de la traiter en signature externe (qui affichait « intact »).
            return $this->signatureByCms($provided);
        }

        $latest = null;

        foreach ($this->signaturesOf($sha256)->lazy(50) as $candidate) {
            $latest ??= $candidate;

            if ($this->signatureStatus($candidate) === 'valid') {
                return $candidate;
            }
        }

        return $latest;
    }

    /** Nombre de signatures en cours pour ce contenu (affiché quand il y en a plusieurs). */
    public function countSignatures(string $sha256): int
    {
        return $this->signaturesOf($sha256)->count();
    }

    /**
     * Octets d'une signature, pour comparer un fichier fourni à une signature enregistrée :
     * CMS en DER (le PEM est converti), signature brute pour les anciens formats.
     * Enregistrée : JSON {signature: base64} ou base64 brut. Fournie : JSON ou binaire brut.
     */
    /**
     * Signature enregistrée dont le CMS est exactement `$der`, retrouvée par le certificat du
     * signataire qu'il embarque (seules les signatures de cette clé sont comparées).
     */
    private function signatureByCms(string $der): ?Signature
    {
        if (! $this->cms->looksLikeCms($der)) {
            return null;
        }

        foreach ($this->cms->certificates($der) as $certificate) {
            $keys = KeyPair::whereIn('certificate_data', array_unique([$certificate, trim($certificate), trim($certificate)."\n"]))->pluck('id');

            if ($keys->isEmpty()) {
                continue;
            }

            $candidates = Signature::whereIn('key_pair_id', $keys)->with(['keyPair', 'signer', 'file'])->lazy(50);

            foreach ($candidates as $candidate) {
                $stored = $this->signatureBytes((string) $candidate->signature_value, stored: true);

                if ($stored !== null && $candidate->file !== null && hash_equals($stored, $der)) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    private function signatureBytes(string $value, bool $stored): ?string
    {
        try {
            if ($this->cms->looksLikeCms($value)) {
                return str_contains($value, '-----BEGIN') ? $this->cms->pemToDer($value) : $value;
            }
        } catch (\Throwable) {
            return null;
        }

        $json = json_decode($value, true);

        if (is_array($json) && isset($json['signature'])) {
            return base64_decode((string) $json['signature'], true) ?: null;
        }

        if ($stored) {
            return base64_decode(trim($value), true) ?: null;
        }

        return $value !== '' ? $value : null;
    }

    /**
     * Vérifie un document connu du système (signature choisie par findSignature) et
     * journalise la vérification.
     *
     * @return array{verification: SignatureVerification, signature: Signature, success: bool, document_integrity: bool, signature_valid: bool, signature_status: string, key_valid: bool, certificate_trust: string, timestamp: array, signatures_found: int}
     */
    public function verifyInternal(
        Signature $signature,
        UploadedFile $file,
        ?UploadedFile $signatureFile,
        Request $request,
        float $startTime,
        ?int $verifierId,
        bool $isPublic,
        bool $withToken,
    ): array {
        $fileSigned = $signature->file;

        // Information de confiance du certificat (n'influence `success` que s'il est révoqué :
        // les clés créées avant l'AC interne ont un certificat auto-signé mais restent utilisables).
        $certificateTrust = $this->certificateTrust($signature->keyPair?->certificate_data);
        $status = $this->statusWithTrust($signature, $certificateTrust);

        $currentHash = hash_file('sha256', $file->getRealPath());
        $documentIntegrity = hash_equals($fileSigned->file_hash, $currentHash);
        // La cryptographie seule ne suffit pas : une signature révoquée ou expirée est invalide.
        $signatureValid = $status === 'valid' && $this->verifySignatureFile($signature, $file->getRealPath());
        // La clé doit exister et ne pas être révoquée (révocation déjà couverte par $status).
        // Avant, `isValid()` exigeait aussi une clé active et non expirée *aujourd'hui* :
        // désactiver une clé, ou la laisser expirer, invalidait toutes ses signatures passées.
        $keyValid = $signature->keyPair !== null && ! $signature->keyPair->is_revoked;
        $success = $documentIntegrity && $signatureValid && $keyValid;

        $timestamp = $this->timestampStatus($signature);

        $verification = $this->record([
            'signature_id' => $signature->id,
            'verifier_id' => $verifierId,
            'verified_hash' => $currentHash,
            'expected_hash' => $fileSigned->file_hash,
            'result' => $success,
            'verification_type' => $signatureFile ? 'signature' : 'hash',
            'verification_details' => [
                'document_integrity' => $documentIntegrity,
                'signature_valid' => $signatureValid,
                'signature_status' => $status,
                'key_valid' => $keyValid,
                'certificate_trust' => $certificateTrust,
                'timestamp' => $timestamp,
                'format' => $signature->signature_format,
                'algorithm' => $signature->algorithm_used,
            ],
            'signature_timestamp' => $signature->signed_at,
            'document_timestamp' => $fileSigned->created_at,
            'verifier_ip' => $request->ip(),
            'verifier_user_agent' => $request->userAgent(),
            'verification_duration_ms' => $this->elapsedMs($startTime),
            'is_public_verification' => $isPublic,
        ], $withToken);

        return [
            'verification' => $verification,
            'signature' => $signature,
            'success' => $success,
            'document_integrity' => $documentIntegrity,
            'signature_valid' => $signatureValid,
            'signature_status' => $status,
            'key_valid' => $keyValid,
            'certificate_trust' => $certificateTrust,
            'timestamp' => $timestamp,
            'signatures_found' => $this->countSignatures($fileSigned->file_hash),
        ];
    }

    /**
     * Vérifie un document « externe » (inconnu du système) à partir d'un fichier de signature.
     *
     * @return array{verification: SignatureVerification, success: bool, document_integrity: bool, signature_valid: bool, signature_status: string, data: array, public_key: string, certificate_trust: string}
     */
    public function verifyExternal(
        UploadedFile $file,
        ?UploadedFile $signatureFile,
        Request $request,
        float $startTime,
        ?int $verifierId,
        bool $isPublic,
        bool $withToken,
    ): array {
        if (! $signatureFile) {
            throw new UserFacingException($this->text('unknown_document'));
        }

        $data = $this->parseExternalSignature((string) file_get_contents($signatureFile->getRealPath()));

        if (! $data || ! isset($data['signature'])) {
            throw new UserFacingException($this->text('invalid_format'));
        }

        if (isset($data['cms'])) {
            // CMS : la signature est vérifiée avec le certificat qu'elle embarque.
            $cmsResult = $this->cms->verify($file->getRealPath(), $data['cms']);
            $publicKey = isset($cmsResult['signers'][0]) ? $this->cms->publicKeyFromCertificate($cmsResult['signers'][0]) : null;
            $signatureValid = $cmsResult['valid'];
            $data['signer'] ??= $this->certificateCommonName($cmsResult['signers'][0] ?? null);
        } else {
            $cmsResult = null;
            $publicKey = $this->externalPublicKey($data);

            if ($publicKey) {
                $signatureValid = $this->opensslVerify(
                    (string) file_get_contents($file->getRealPath()),
                    base64_decode($data['signature'], true) ?: '',
                    $publicKey
                );
            }
        }

        if (! $publicKey) {
            throw new UserFacingException($this->text(isset($data['cms']) ? 'invalid_format' : 'no_public_key'));
        }

        $certificateTrust = $this->certificateTrust($cmsResult['signers'][0] ?? null);

        // Certificat révoqué par l'autorité : la clé a été révoquée (peut-être compromise),
        // la signature ne vaut plus rien même si elle est mathématiquement correcte.
        // Certificat non émis par l'AC (auto-signé, autre autorité, clé publique fournie dans
        // le fichier) : la signature peut être mathématiquement correcte, mais n'importe qui
        // peut en fabriquer une au nom de n'importe qui. Avant, elle était déclarée « valide »
        // avec le nom choisi par son auteur.
        $confirmed = in_array($certificateTrust, [CertificateAuthority::TRUSTED, CertificateAuthority::EXPIRED], true);
        $status = match (true) {
            $certificateTrust === CertificateAuthority::REVOKED => 'key_revoked',
            ! $confirmed => 'untrusted',
            default => 'valid',
        };

        if ($status === 'key_revoked') {
            $signatureValid = false;
        }

        // Ce que le fichier affirme (nom, date) n'est repris que si l'AC en répond.
        if (! $confirmed) {
            $data['signer'] = isset($data['signer'])
                ? __(':name (unconfirmed)', ['name' => mb_substr((string) $data['signer'], 0, 200)])
                : null;
            $data['timestamp'] = null;
        }

        $fileHash = hash_file('sha256', $file->getRealPath());
        $documentIntegrity = isset($data['file_hash']) ? hash_equals((string) $data['file_hash'], $fileHash) : true;
        $success = $signatureValid && $documentIntegrity && $status === 'valid';

        $verification = $this->record([
            'signature_id' => null,
            'verifier_id' => $verifierId,
            'verified_hash' => $fileHash,
            'expected_hash' => $data['file_hash'] ?? null,
            'result' => $success,
            'verification_type' => 'external',
            'verification_details' => [
                'signature_valid' => $signatureValid,
                'document_integrity' => $documentIntegrity,
                'signature_status' => $status,
                'format' => $data['format'] ?? 'unknown',
                'certificate_trust' => $certificateTrust,
                'external' => true,
            ],
            'signature_timestamp' => $data['timestamp'] ?? null,
            'verifier_ip' => $request->ip(),
            'verifier_user_agent' => $request->userAgent(),
            'verification_duration_ms' => $this->elapsedMs($startTime),
            'is_public_verification' => $isPublic,
        ], $withToken);

        return [
            'verification' => $verification,
            'success' => $success,
            'document_integrity' => $documentIntegrity,
            'signature_valid' => $signatureValid,
            'signature_status' => $status,
            'data' => $data,
            'public_key' => $publicKey,
            'certificate_trust' => $certificateTrust,
        ];
    }

    /** Message d'une vérification externe (résultat de verifyExternal). */
    public function externalMessage(array $result): string
    {
        return $this->text(match (true) {
            $result['signature_status'] === 'key_revoked' => 'key_revoked',
            $result['success'] => 'external_valid',
            $result['signature_status'] === 'untrusted' && $result['signature_valid'] && $result['document_integrity'] => 'external_untrusted',
            default => 'external_invalid',
        });
    }

    /**
     * Vérifie la valeur d'une signature enregistrée contre le contenu brut du document.
     *
     * Formats pris en charge : CMS détaché standard (PEM) ; en lecture seule, les
     * anciennes structures JSON (`pdf`/`PAdES`/`cms`/`CAdES`) et les signatures base64 brutes.
     * Toute erreur renvoie `false` (jamais d'exception).
     */
    public function verifySignature(Signature $signature, string $content): bool
    {
        return $this->checkSignature($signature, null, $content);
    }

    /**
     * Même contrôle, mais à partir d'un fichier : pour une signature CMS (le cas courant),
     * OpenSSL lit le document directement sur le disque. On évite ainsi de charger tout le
     * document en mémoire puis de le recopier dans un fichier temporaire.
     */
    public function verifySignatureFile(Signature $signature, string $path): bool
    {
        return $this->checkSignature($signature, $path, null);
    }

    private function checkSignature(Signature $signature, ?string $path, ?string $content): bool
    {
        try {
            $publicKey = $signature->keyPair?->public_key;

            if (! $publicKey) {
                return false;
            }

            $value = (string) $signature->signature_value;

            // Signature CMS standard (RFC 5652) : le certificat embarqué doit être celui de la clé enregistrée.
            if ($this->cms->looksLikeCms($value)) {
                return $this->verifyCmsAgainstKey($value, $path, $content, $publicKey);
            }

            // Anciennes signatures (JSON ou base64 brut) : le contenu est nécessaire en mémoire.
            $content ??= (string) file_get_contents((string) $path);

            $json = json_decode($value, true);

            if (is_array($json) && isset($json['signature'])) {
                $digest = $json['signedAttributes']['messageDigest'] ?? null;

                if ($digest !== null && ! hash_equals(base64_decode($digest, true) ?: '', hash('sha256', $content, true))) {
                    return false;
                }

                return $this->opensslVerify($content, base64_decode($json['signature'], true) ?: '', $publicKey);
            }

            return $this->opensslVerify($content, base64_decode((string) $signature->signature_value, true) ?: '', $publicKey);
        } catch (\Throwable $e) {
            Log::error('Signature verification error: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Recontrôle une signature enregistrée à partir du document conservé sur le disque :
     * empreinte du document et signature cryptographique, recalculées à l'instant.
     *
     * Sert la vérification publique par token, qui ne doit pas se contenter du drapeau
     * `is_valid` enregistré en base (posé à la création, il ne prouve rien sur le document).
     *
     * @return array{signature_valid: bool, document_integrity: bool, recomputed: bool, status: string}
     */
    public function recheck(Signature $signature): array
    {
        $status = $this->statusWithTrust($signature, $this->certificateTrust($signature->keyPair?->certificate_data));
        $result = $this->recompute($signature);

        // Révoquée ou expirée : invalide, quoi que dise la cryptographie. L'intégrité du
        // document, elle, reste celle mesurée (dire « document modifié » serait faux).
        if ($status !== 'valid') {
            $result['signature_valid'] = false;
        }

        return $result + ['status' => $status];
    }

    /**
     * Rapport complet du recontrôle d'une signature enregistrée, prêt à afficher : sert la
     * vérification publique par token et le bouton « Vérifier » d'une signature (compte connecté).
     *
     * @return array{success: bool, message: string, details: array<string, mixed>}
     */
    public function recheckReport(Signature $signature): array
    {
        $signature->loadMissing(['file', 'signer', 'keyPair']);
        $recheck = $this->recheck($signature);
        $key = $signature->keyPair;

        $details = [
            'signature_valid' => $recheck['signature_valid'],
            'signature_status' => $recheck['status'],
            'document_integrity' => $recheck['document_integrity'],
            // Faux si le document n'est plus conservé : l'intégrité n'a pas pu être mesurée
            // (ce n'est pas un document modifié).
            'document_checked' => $recheck['recomputed'],
            // Recalculé à chaque appel : une clé révoquée depuis apparaît comme telle.
            'certificate_trust' => $this->certificateTrust($key?->certificate_data),
            'timestamp' => $this->timestampStatus($signature),
            'signer' => $signature->signer->name ?? __('Unknown'),
            'signed_at' => $signature->signed_at?->toIso8601String(),
            'algorithm' => $signature->algorithm_used,
            'fingerprint' => KeyFingerprint::short($key->public_key ?? ''),
            'file_name' => $signature->file->original_file_name ?? __('Unknown document'),
        ];

        if (! $recheck['recomputed']) {
            $details['warning'] = __('The document is no longer stored: its integrity could not be recomputed.');
        }

        if ($key && $key->certificate_data) {
            $details['certificate_info'] = [
                'issuer' => $key->certificate_issuer ?? __('Unknown'),
                'valid_from' => $key->valid_from?->toIso8601String(),
                'valid_to' => $key->valid_to?->toIso8601String(),
            ];
        }

        $success = $recheck['signature_valid'] && $recheck['document_integrity'];
        $message = ! $recheck['recomputed'] && $recheck['status'] === 'valid'
            ? $this->text('document_not_stored') // et non « document modifié »
            : $this->message($success, $recheck['document_integrity'], $recheck['signature_valid'], $recheck['status']);

        return [
            'success' => $success,
            'message' => $message,
            'details' => $details,
        ];
    }

    /** @return array{signature_valid: bool, document_integrity: bool, recomputed: bool} */
    private function recompute(Signature $signature): array
    {
        $file = $signature->file;
        $path = $file?->getRawOriginal('file_path');

        // Document plus conservé (expiré ou supprimé) : on ne peut plus rien recalculer,
        // on s'en tient à l'état enregistré et on le signale à l'appelant.
        if (! $file || ! $path || ! Storage::disk('local')->exists($path)) {
            return [
                'signature_valid' => (bool) $signature->is_valid,
                'document_integrity' => false,
                'recomputed' => false,
            ];
        }

        $absolute = Storage::disk('local')->path($path);

        return [
            'signature_valid' => $this->verifySignatureFile($signature, $absolute),
            'document_integrity' => hash_equals((string) $file->file_hash, (string) hash_file('sha256', $absolute)),
            'recomputed' => true,
        ];
    }

    /** Lit un fichier de signature externe : CMS/PKCS#7 (PEM ou DER), JSON ou signature binaire brute. */
    public function parseExternalSignature(string $content): ?array
    {
        $data = json_decode($content, true);

        if (is_array($data) && isset($data['signature'])) {
            return $data;
        }

        if ($this->cms->looksLikeCms($content)) {
            return [
                'format' => 'CMS',
                'signature' => base64_encode($content),
                'cms' => $content,
            ];
        }

        if ($this->isBinary($content)) {
            return [
                'format' => 'raw',
                'signature' => base64_encode($content),
            ];
        }

        return null;
    }

    /**
     * État de l'horodatage d'une signature.
     *
     * status : trusted (RFC 3161, TSA reconnue) | untrusted_tsa (RFC 3161 valide, TSA non reconnue)
     *          | invalid (jeton RFC 3161 qui ne correspond plus) | internal (heure du serveur) | none
     *
     * @return array{status: string, time: ?string}
     */
    public function timestampStatus(Signature $signature): array
    {
        $token = json_decode((string) $signature->timestamp_token, true);

        if (! is_array($token)) {
            return ['status' => 'none', 'time' => null];
        }

        if (($token['type'] ?? 'internal') !== 'rfc3161') {
            return ['status' => 'internal', 'time' => $token['time'] ?? null];
        }

        try {
            $der = $this->cms->pemToDer((string) $signature->signature_value);
            $result = $this->timestamps->verifyToken(base64_decode((string) ($token['token'] ?? ''), true) ?: '', hash('sha256', $der, true));
        } catch (\Throwable) {
            return ['status' => 'invalid', 'time' => null];
        }

        if (! $result['valid']) {
            return ['status' => 'invalid', 'time' => null];
        }

        return ['status' => $result['trusted'] ? 'trusted' : 'untrusted_tsa', 'time' => $result['gen_time']];
    }

    /**
     * Statut de confiance d'un certificat vis-à-vis de l'AC interne :
     * trusted | self_signed | untrusted | expired | revoked | invalid | unknown (pas de certificat).
     */
    public function certificateTrust(?string $certificatePem): string
    {
        return $certificatePem ? $this->authority->validateChain($certificatePem)['status'] : 'unknown';
    }

    /** CMS valide ET signé par la clé enregistrée (le certificat embarqué ne suffit pas). */
    private function verifyCmsAgainstKey(string $cms, ?string $path, ?string $content, string $publicKey): bool
    {
        $result = $path !== null
            ? $this->cms->verify($path, $cms)
            : $this->cms->verifyContent((string) $content, $cms);

        if (! $result['valid']) {
            return false;
        }

        $expected = preg_replace('/\s+/', '', $publicKey);

        foreach ($result['signers'] as $certificate) {
            $signerKey = $this->cms->publicKeyFromCertificate($certificate);

            if ($signerKey !== null && hash_equals($expected, preg_replace('/\s+/', '', $signerKey))) {
                return true;
            }
        }

        return false;
    }

    private function certificateCommonName(?string $certificatePem): ?string
    {
        $parsed = $certificatePem ? @openssl_x509_parse($certificatePem) : false;

        return $parsed['subject']['CN'] ?? null;
    }

    private function externalPublicKey(array $data): ?string
    {
        if (! empty($data['public_key'])) {
            return $data['public_key'];
        }

        if (! empty($data['certificates'][0])) {
            $certificate = @openssl_x509_read($data['certificates'][0]);

            return $certificate ? (openssl_pkey_get_details(openssl_pkey_get_public($certificate))['key'] ?? null) : null;
        }

        return null;
    }

    private function opensslVerify(string $content, string $signature, string $publicKey): bool
    {
        if ($signature === '') {
            return false;
        }

        return openssl_verify($content, $signature, $publicKey, OPENSSL_ALGO_SHA256) === 1;
    }

    private function isBinary(string $content): bool
    {
        return ! mb_check_encoding($content, 'UTF-8') || preg_match('/[^\x20-\x7E\r\n\t]/', $content) === 1;
    }

    private function elapsedMs(float $startTime): int
    {
        return (int) round((microtime(true) - $startTime) * 1000);
    }
}
