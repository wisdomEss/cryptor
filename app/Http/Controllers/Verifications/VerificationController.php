<?php

namespace App\Http\Controllers\Verifications;

use App\Exceptions\UserFacingException;
use App\Http\Controllers\Controller;
use App\Http\Resources\VerificationDetailResource;
use App\Models\Signature;
use App\Models\SignatureVerification;
use App\Services\Keys\KeyFingerprint;
use App\Services\Verification\SignatureVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class VerificationController extends Controller
{
    public function __construct(private readonly SignatureVerifier $verifier) {}

    /**
     * Display a listing of verifications.
     */
    public function index(Request $request)
    {
        $query = SignatureVerification::query()
            // Colonnes explicites : la liste n'affiche qu'un nom de fichier et un nom de
            // signataire, mais chargeait la signature entière — dont `signature_value`,
            // le conteneur CMS, pour chacune des 15 lignes.
            ->select([
                'id', 'signature_id', 'verifier_id', 'result', 'verification_type',
                'is_public_verification', 'verified_at', 'verification_duration_ms',
                'verification_token',
            ])
            ->with([
                'signature:id,file_id,signer_id',
                'signature.file:id,original_file_name,uploader_id',
                'signature.signer:id,name',
                'verifier:id,name,email',
            ])
            ->whereHas('signature', function ($q) {
                $q->where('signer_id', Auth::id()) // Verifications of user's signatures
                    ->orWhereHas('file', function ($subQ) {
                        $subQ->where('uploader_id', Auth::id()); // Or files uploaded by user
                    });
            });

        // Filtre par recherche (nom du fichier)
        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('signature.file', function ($q) use ($search) {
                $q->where('original_file_name', 'like', "%{$search}%");
            });
        }

        // Filtre par résultat
        if ($request->filled('result')) {
            if ($request->result === 'valid') {
                $query->where('result', true);
            } elseif ($request->result === 'invalid') {
                $query->where('result', false);
            }
        }

        // Filtre par type
        if ($request->filled('type')) {
            if ($request->type === 'public') {
                $query->where('is_public_verification', true);
            } elseif ($request->type !== 'all') {
                $query->where('verification_type', $request->type)
                    ->where('is_public_verification', false);
            }
        }

        // Filtre par date
        if ($request->filled('date_from')) {
            $query->whereDate('verified_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('verified_at', '<=', $request->date_to);
        }

        // Compteurs d'en-tête : calculés en SQL sur toute la sélection filtrée, et non sur
        // la seule page affichée (ils comptaient avant les 15 lignes reçues par le navigateur).
        $counts = (clone $query)->setEagerLoads([])->select([])
            ->selectRaw('sum(case when result = 1 then 1 else 0 end) as valid')
            ->selectRaw('sum(case when result = 0 then 1 else 0 end) as invalid')
            ->selectRaw('sum(case when is_public_verification = 1 then 1 else 0 end) as public')
            ->toBase()
            ->first();

        // Pagination (taille bornée : un per_page arbitraire chargerait toute la table)
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);
        $verifications = $query->latest('verified_at')
            ->orderByDesc('id') // départage les dates égales : pas de ligne répétée ou sautée d'une page à l'autre
            ->paginate($perPage)
            ->withQueryString();

        // Formater les données
        $formattedVerifications = collect($verifications->items())->map(function ($verif) {
            return [
                'id' => $verif->id,
                'result' => $verif->result,
                'verification_type' => $verif->verification_type,
                'is_public_verification' => $verif->is_public_verification,
                'verified_at' => $verif->verified_at?->toIso8601String(),
                'verification_duration_ms' => $verif->verification_duration_ms,
                'token' => $verif->verification_token,
                'signature' => [
                    'id' => $verif->signature->id,
                    'file_name' => $verif->signature->file->original_file_name ?? __('Unknown'),
                    'signer_name' => $verif->signature->signer->name ?? __('Unknown'),
                ],
                'verifier' => $verif->verifier ? [
                    'id' => $verif->verifier->id,
                    'name' => $verif->verifier->name,
                    'email' => $verif->verifier->email,
                ] : null,
            ];
        });

        return Inertia::render('verifications/Index', [
            'verifications' => $formattedVerifications,
            'filters' => $request->only(['search', 'result', 'type', 'date_from', 'date_to']),
            'stats' => [
                'valid' => (int) ($counts->valid ?? 0),
                'invalid' => (int) ($counts->invalid ?? 0),
                'public' => (int) ($counts->public ?? 0),
            ],
            'pagination' => [
                'current_page' => $verifications->currentPage(),
                'last_page' => $verifications->lastPage(),
                'per_page' => $verifications->perPage(),
                'total' => $verifications->total(),
            ],
        ]);
    }

    /**
     * Page de vérification. Avec `?signature_id=` (bouton « Vérifier » d'une signature), la
     * signature est recontrôlée tout de suite à partir du document conservé : pas besoin de
     * renvoyer les fichiers. Simple lecture : rien n'est inscrit au journal.
     */
    public function create(Request $request)
    {
        $signatureCheck = null;

        if ($request->filled('signature_id')) {
            $signature = Signature::find((int) $request->query('signature_id'));
            abort_if($signature === null, 404);
            $this->authorize('view', $signature); // 404 si ce n'est pas la sienne

            $signatureCheck = $this->verifier->recheckReport($signature);
        }

        return inertia('verifications/Create', [
            'recentSignatures' => $this->getRecentSignatures(),
            'signatureCheck' => $signatureCheck,
        ]);
    }

    /**
     * Vérification d'un document, signé dans notre système ou externe.
     */
    public function store(Request $request)
    {
        $request->validate([
            'file' => 'required|file|max:10240',
            'signature_file' => 'nullable|file|max:5120',
            'include_details' => 'boolean',
        ]);

        $startTime = microtime(true);

        try {
            DB::beginTransaction();

            $file = $request->file('file');
            $signatureFile = $request->file('signature_file');

            // Document connu ? Avec un fichier de signature, c'est celle-là qui doit être reconnue.
            $signature = $this->verifier->findSignature(hash_file('sha256', $file->getRealPath()), $signatureFile);

            $result = $signature
                ? $this->verifyInternal($signature, $file, $signatureFile, $request, $startTime)
                : $this->verifyExternal($file, $signatureFile, $request, $startTime);

            DB::commit();

            return Inertia::render('verifications/Create', [
                'recentSignatures' => $this->getRecentSignatures(),
                'verificationResult' => $result,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            \Log::error('Verification failed', ['exception' => $e]);

            return Inertia::render('verifications/Create', [
                'recentSignatures' => $this->getRecentSignatures(),
                'verificationResult' => [
                    'success' => false,
                    'message' => __('Verification failed: :reason', ['reason' => UserFacingException::safeMessage($e)]),
                    'details' => [],
                ],
            ]);
        }
    }

    private function verifyInternal($signature, $file, $signatureFile, Request $request, float $startTime): array
    {
        $r = $this->verifier->verifyInternal(
            $signature, $file, $signatureFile, $request, $startTime,
            verifierId: auth()->id(),
            isPublic: ! auth()->check(),
            withToken: (bool) $request->include_details,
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
                'signed_at' => $signature->signed_at->toIso8601String(),
                'algorithm' => $signature->algorithm_used,
                'fingerprint' => KeyFingerprint::short($signature->keyPair->public_key ?? ''),
                'signatures_found' => $r['signatures_found'],
            ],
            'id' => $r['verification']->id,
            'token' => $r['verification']->verification_token,
        ];
    }

    private function verifyExternal($file, $signatureFile, Request $request, float $startTime): array
    {
        $r = $this->verifier->verifyExternal(
            $file, $signatureFile, $request, $startTime,
            verifierId: auth()->id(),
            isPublic: ! auth()->check(),
            withToken: false,
        );

        return [
            'success' => $r['success'],
            'message' => $this->verifier->externalMessage($r),
            'details' => [
                'signature_valid' => $r['signature_valid'],
                'signature_status' => $r['signature_status'],
                'document_integrity' => $r['document_integrity'],
                'certificate_trust' => $r['certificate_trust'],
                'external' => true,
            ],
            'id' => $r['verification']->id,
        ];
    }

    /**
     * Signatures récentes de l'utilisateur connecté (signées ou déposées par lui).
     */
    private function getRecentSignatures()
    {
        return Signature::query()
            ->select(['id', 'file_id', 'signer_id', 'signed_at'])
            ->with(['file:id,original_file_name,uploader_id', 'signer:id,name'])
            ->where(function ($q) {
                $q->where('signer_id', Auth::id())
                    ->orWhereHas('file', fn ($f) => $f->where('uploader_id', Auth::id()));
            })
            ->latest()
            ->take(5)
            ->get()
            ->map(fn ($signature) => [
                'id' => $signature->id,
                'file_name' => $signature->file?->original_file_name,
                'signer_name' => $signature->signer?->name,
                'signed_at' => $signature->signed_at?->diffForHumans(),
            ]);
    }

    /**
     * Afficher les détails d'une vérification
     */
    public function show($id)
    {
        $verification = SignatureVerification::with([
            'signature.file',
            'signature.signer:id,name,email',
            'signature.keyPair:id,key_name,algorithm_used,key_size,public_key',
            'verifier:id,name,email',
        ])->findOrFail($id);

        // SignatureVerificationPolicy : auteur de la vérification, signataire ou uploader (404 sinon).
        $this->authorize('view', $verification);

        return inertia('verifications/Show', [
            'verification' => VerificationDetailResource::make($verification)->resolve(),
        ]);
    }
}
