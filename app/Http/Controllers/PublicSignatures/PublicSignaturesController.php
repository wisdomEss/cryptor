<?php

namespace App\Http\Controllers\PublicSignatures;

use App\Exceptions\UserFacingException;
use App\Http\Controllers\Controller;
use App\Models\SignatureVerification;
use App\Services\Keys\KeyFingerprint;
use App\Services\Verification\SignatureVerifier;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PublicSignaturesController extends Controller
{
    public function __construct(private readonly SignatureVerifier $verifier) {}

    /**
     * Affiche la page de vérification publique
     */
    public function index(Request $request)
    {
        return Inertia::render('publicVerifications/Index', [
            // Lien de partage : /verifications/public?token=... La page lance alors la vérification.
            'initialToken' => $this->tokenFromQuery($request),
        ]);
    }

    /**
     * Token de partage présent dans l'URL, s'il a la forme attendue (64 caractères hexadécimaux).
     * Accepte aussi l'ancienne forme erronée `?<token>=` que généraient les pages connectées.
     */
    private function tokenFromQuery(Request $request): ?string
    {
        $candidates = [$request->query('token'), ...array_map('strval', array_keys($request->query()))];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && preg_match('/^[a-f0-9]{64}$/', $candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Point d'entrée unique pour la vérification publique
     * - Si token fourni → vérification par token
     * - Si fichier uploadé → vérification par upload
     */
    public function verify(Request $request)
    {

        // Si un token est fourni, vérifier par token
        if ($request->filled('token')) {
            return $this->verifyByToken($request);
        }

        // Sinon, vérifier par upload de fichier
        return $this->verifyByUpload($request);
    }

    /**
     * Vérifie un document via token (optionnel)
     */
    private function verifyByToken(Request $request)
    {
        $request->validate([
            'token' => 'required|string',
        ]);

        $startTime = microtime(true);

        try {
            // Rechercher la vérification par token
            $verification = SignatureVerification::where('verification_token', $request->token)
                ->with(['signature.file', 'signature.signer', 'signature.keyPair'])
                ->first();

            if (! $verification) {
                return response()->json([
                    'success' => false,
                    'message' => __('Invalid verification token.'),
                    'details' => [
                        'signature_valid' => false,
                        'document_integrity' => false,
                        'signer' => __('Unknown'),
                        'signed_at' => null,
                        'algorithm' => __('Unknown'),
                        'fingerprint' => '',
                        'warning' => __('This token does not exist in our system.'),
                    ],
                ]);
            }

            $signature = $verification->signature;

            if (! $signature) {
                return response()->json([
                    'success' => false,
                    'message' => __('No signature found for this token.'),
                    'details' => [
                        'signature_valid' => false,
                        'document_integrity' => false,
                        'signer' => __('Unknown'),
                        'signed_at' => null,
                        'algorithm' => __('Unknown'),
                        'fingerprint' => '',
                    ],
                ]);
            }

            // La signature est réellement recontrôlée (empreinte du document + signature
            // cryptographique) : `is_valid` est un drapeau posé à la main par le signataire,
            // il ne peut pas servir de réponse à un tiers.
            $recheck = $this->verifier->recheck($signature);

            $details = [
                'signature_valid' => $recheck['signature_valid'],
                'signature_status' => $recheck['status'],
                'document_integrity' => $recheck['document_integrity'],
                // Recalculé à chaque appel : une clé révoquée depuis apparaît comme telle.
                'certificate_trust' => $this->verifier->certificateTrust($signature->keyPair?->certificate_data),
                'timestamp' => $this->verifier->timestampStatus($signature),
                'signer' => $signature->signer->name ?? __('Unknown'),
                'signed_at' => $signature->signed_at?->toIso8601String(),
                'algorithm' => $signature->algorithm_used,
                'fingerprint' => KeyFingerprint::short($signature->keyPair->public_key ?? ''),
                'file_name' => $signature->file->original_file_name ?? __('Unknown document'),
                'verification_date' => $verification->verified_at?->toIso8601String(),
            ];

            if (! $recheck['recomputed']) {
                $details['warning'] = __('The document is no longer stored: its integrity could not be recomputed.');
            }

            if ($signature->keyPair && $signature->keyPair->certificate_data) {
                $details['certificate_info'] = [
                    'issuer' => $signature->keyPair->certificate_issuer ?? __('Unknown'),
                    'valid_from' => $signature->keyPair->valid_from?->toIso8601String(),
                    'valid_to' => $signature->keyPair->valid_to?->toIso8601String(),
                ];
            }

            // Le rejeu d'un token ne modifie pas l'enregistrement d'origine (IP et navigateur du vérificateur initial).

            $success = $recheck['signature_valid'] && $recheck['document_integrity'];

            return response()->json([
                'success' => $success,
                'message' => $this->verifier->message(
                    $success,
                    $recheck['document_integrity'],
                    $recheck['signature_valid'],
                    $recheck['status'],
                ),
                'details' => $details,
                'verification_id' => $verification->id,
                'token' => $request->token,
            ]);

        } catch (\Exception $e) {
            \Log::error('Public verification by token failed', ['exception' => $e]);

            return response()->json([
                'success' => false,
                'message' => __('Verification error: :reason', ['reason' => UserFacingException::safeMessage($e)]),
                'details' => [
                    'signature_valid' => false,
                    'document_integrity' => false,
                    'signer' => __('Unknown'),
                    'signed_at' => null,
                    'algorithm' => __('Unknown'),
                    'fingerprint' => '',
                ],
            ], 500);
        }
    }

    /**
     * Vérifie un document uploadé (sans token)
     */
    private function verifyByUpload(Request $request)
    {
        $request->validate([
            'file' => 'required|file|max:10240',
            'signature_file' => 'nullable|file|max:5120',
        ]);

        $startTime = microtime(true);

        try {
            // Pas de transaction : hacher un fichier de 10 Mo puis le vérifier avec OpenSSL
            // prend du temps, et immobilisait une connexion de base pendant tout ce temps
            // sur un point d'entrée public. La journalisation est une écriture unique.
            $file = $request->file('file');
            $signatureFile = $request->file('signature_file');

            // Document connu ? Avec un fichier de signature, c'est celle-là qui doit être reconnue.
            $signature = $this->verifier->findSignature(hash_file('sha256', $file->getRealPath()), $signatureFile);

            $result = $signature
                ? $this->verifyInternalDocument($signature, $file, $signatureFile, $request, $startTime)
                : $this->verifyExternalDocument($file, $signatureFile, $request, $startTime);

            return response()->json($result);
        } catch (\Exception $e) {
            // Résultat attendu (document inconnu ou modifié, signature illisible...) : ce n'est pas
            // une panne. Seules les erreurs inattendues sont journalisées et renvoient un 500.
            $expected = $e instanceof UserFacingException;

            if (! $expected) {
                \Log::error('Public verification by upload failed', ['exception' => $e]);
            }

            return response()->json([
                'success' => false,
                'message' => $expected
                    ? $e->getMessage()
                    : __('Verification error: :reason', ['reason' => UserFacingException::generic()]),
                'details' => [
                    'signature_valid' => false,
                    'document_integrity' => false,
                    'signer' => __('Unknown'),
                    'signed_at' => null,
                    'algorithm' => __('Unknown'),
                    'fingerprint' => '',
                    'warning' => $expected ? __('No signature could be confirmed for this document.') : __('The document could not be verified.'),
                ],
            ], $expected ? 422 : 500);
        }
    }

    private function verifyInternalDocument($signature, $file, $signatureFile, Request $request, float $startTime): array
    {
        $r = $this->verifier->verifyInternal(
            $signature, $file, $signatureFile, $request, $startTime,
            verifierId: null,
            isPublic: true,
            withToken: true,
        );

        return [
            'success' => $r['success'],
            'message' => $this->verifier->message($r['success'], $r['document_integrity'], $r['signature_valid'], $r['signature_status']),
            'details' => [
                'signature_valid' => $r['signature_valid'],
                'signature_status' => $r['signature_status'],
                'document_integrity' => $r['document_integrity'],
                'certificate_trust' => $r['certificate_trust'],
                'timestamp' => $r['timestamp'],
                'signer' => $signature->signer->name ?? __('Unknown'),
                'signed_at' => $signature->signed_at?->toIso8601String(),
                'algorithm' => $signature->algorithm_used,
                'fingerprint' => KeyFingerprint::short($signature->keyPair->public_key ?? ''),
                'file_name' => $signature->file?->original_file_name,
                'signatures_found' => $r['signatures_found'],
            ],
            'verification_id' => $r['verification']->id,
            'token' => $r['verification']->verification_token,
        ];
    }

    private function verifyExternalDocument($file, $signatureFile, Request $request, float $startTime): array
    {
        $r = $this->verifier->verifyExternal(
            $file, $signatureFile, $request, $startTime,
            verifierId: null,
            isPublic: true,
            withToken: true,
        );

        $data = $r['data'];

        return [
            'success' => $r['success'],
            'message' => $this->verifier->text(match (true) {
                $r['signature_status'] === 'key_revoked' => 'key_revoked',
                $r['success'] => 'external_valid',
                default => 'external_invalid',
            }),
            'details' => [
                'signature_valid' => $r['signature_valid'],
                'signature_status' => $r['signature_status'],
                'document_integrity' => $r['document_integrity'],
                'certificate_trust' => $r['certificate_trust'],
                'signer' => $data['signer'] ?? __('External signer'),
                'signed_at' => $data['timestamp'] ?? null,
                'algorithm' => $data['algorithm'] ?? __('Unknown'),
                'fingerprint' => KeyFingerprint::short($r['public_key']),
                'warning' => __('External document: not registered in our system.'),
            ],
            'verification_id' => $r['verification']->id,
            'token' => $r['verification']->verification_token,
        ];
    }
}
