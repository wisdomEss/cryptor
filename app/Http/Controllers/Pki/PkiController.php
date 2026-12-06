<?php

namespace App\Http\Controllers\Pki;

use App\Http\Controllers\Controller;
use App\Services\Crypto\CertificateAuthority;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Informations publiques de l'infrastructure de clés (sans authentification) :
 * de quoi permettre à un tiers de valider un certificat ou une signature hors de CRYPTOR.
 */
class PkiController extends Controller
{
    private const PER_PAGE = 50;

    public function __construct(private readonly CertificateAuthority $ca) {}

    /** Certificat de l'AC (PEM), à utiliser avec `openssl ... -CAfile`. */
    public function certificate()
    {
        return response($this->ca->certificate(), 200, [
            'Content-Type' => 'application/x-x509-ca-cert',
            'Content-Disposition' => 'attachment; filename="cryptor-ca.crt"',
            // Contenu public et quasi immuable (l'AC vit dix ans) : il n'y a aucune
            // raison de le régénérer à chaque téléchargement.
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Liste des certificats révoqués, signée par l'AC.
     * Seuls le numéro de série et la date sont publiés (jamais le motif de révocation).
     */
    public function revocations()
    {
        // La liste est signée et datée : une minute de cache suffit à absorber les
        // rafales sans retarder la prise en compte d'une révocation.
        return response()->json($this->ca->revocationList())
            ->header('Cache-Control', 'public, max-age=60');
    }

    /**
     * Liste de révocation présentée comme une page : recherche par numéro de série,
     * plus récentes en premier, 50 par page. Mêmes données que le JSON signé (numéro et date).
     */
    public function revocationsPage(Request $request): Response
    {
        $list = $this->ca->revocationList()['payload'];

        // Numéro de série saisi avec ou sans « : » ni espaces, en majuscules ou non.
        $search = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', (string) $request->query('serial', '')));

        $revoked = collect($list['revoked'])
            ->when($search !== '', fn ($c) => $c->filter(
                fn ($r) => str_contains(strtoupper((string) $r['serial']), $search),
            ))
            ->sortByDesc('revoked_at')
            ->values();

        $page = LengthAwarePaginator::resolveCurrentPage();
        $paginator = new LengthAwarePaginator($revoked->forPage($page, self::PER_PAGE)->values(), $revoked->count(), self::PER_PAGE, $page);

        return Inertia::render('pki/Revocations', [
            'issuer' => $list['issuer'],
            'generatedAt' => $list['generated_at'],
            'revoked' => $paginator->items(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'filters' => ['serial' => $search],
        ]);
    }
}
