<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Signature extends Model
{
    // Suppression logique : la ligne et le journal de ses vérifications restent, seul le
    // fichier .p7s est effacé du disque (SignatureManager::delete).
    use HasFactory, SoftDeletes;

    protected $table = 'signatures';

    protected $fillable = [
        'file_id',
        'key_pair_id',
        'signer_id',
        'signature_value',
        'signature_file_path',
        'signature_format',
        'algorithm_used',
        'signing_reason',
        'signing_location',
        'contact_info',
        'visual_signature_data',
        'is_valid',
        'validation_status',
        'validation_message',
        'nonce_value',
        'timestamp_token',
        'signing_ip',
        'signing_device_info',
        'validated_at',
        'revoked_at',
        'revocation_reason',
    ];

    protected $casts = [
        'is_valid' => 'boolean',
        'signed_at' => 'datetime',
        'validated_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    protected $appends = ['verification_count'];

    // Relations
    public function file()
    {
        // Document supprimé (logiquement) avec sa dernière signature : son nom reste lisible dans l'historique.
        return $this->belongsTo(FileSigned::class, 'file_id')->withTrashed();
    }

    public function keyPair()
    {
        return $this->belongsTo(KeyPair::class);
    }

    public function signer()
    {
        return $this->belongsTo(User::class, 'signer_id');
    }

    public function verifications()
    {
        return $this->hasMany(SignatureVerification::class);
    }

    public function latestVerification()
    {
        return $this->hasOne(SignatureVerification::class)->latest();
    }

    // Accessors
    public function getVerificationCountAttribute(): int
    {
        return $this->verifications()->count();
    }

    /**
     * État affiché : `revoked` (par le signataire), `key_revoked` (clé révoquée), `expired`
     * (durée choisie à la signature dépassée) ou `valid`. Même règle que la vérification
     * (SignatureVerifier::signatureStatus) ; nécessite `keyPair` et `file`.
     */
    public function status(): string
    {
        return match (true) {
            $this->revoked_at !== null || $this->validation_status === 'revoked' => 'revoked',
            (bool) $this->keyPair?->is_revoked => 'key_revoked',
            (bool) $this->file?->is_expired => 'expired',
            default => 'valid',
        };
    }

    // Scopes
    public function scopeBySigner($query, $userId)
    {
        return $query->where('signer_id', $userId);
    }

    public function scopeByFile($query, $fileId)
    {
        return $query->where('file_id', $fileId);
    }

    /**
     * Compteurs par état, en une requête, sur toute la sélection (pas seulement la page
     * affichée) : révoquées (par le signataire, ou dont la clé est révoquée), expirées,
     * valides (le reste). Une signature est valide dès sa création : il n'y a pas d'étape
     * de validation.
     *
     * @return array{total: int, valid: int, revoked: int, expired: int}
     */
    public static function statusCounts($query): array
    {
        // Sous-requêtes EXISTS plutôt que des jointures : la requête reçue peut filtrer sur des
        // colonnes non qualifiées (`revoked_at`...) qu'une jointure rendrait ambiguës.
        $keyRevoked = 'exists (select 1 from key_pairs where key_pairs.id = signatures.key_pair_id and key_pairs.is_revoked = 1)';
        $fileExpired = 'exists (select 1 from files_signeds where files_signeds.id = signatures.file_id and files_signeds.expires_at < ?)';

        $row = (clone $query)
            ->reorder()
            ->selectRaw('count(*) as total')
            ->selectRaw("sum(case when signatures.revoked_at is not null or {$keyRevoked} then 1 else 0 end) as revoked")
            ->selectRaw("sum(case when signatures.revoked_at is null and not {$keyRevoked} and {$fileExpired} then 1 else 0 end) as expired", [now()])
            ->first();

        $total = (int) ($row->total ?? 0);
        $revoked = (int) ($row->revoked ?? 0);
        $expired = (int) ($row->expired ?? 0);

        return ['total' => $total, 'valid' => $total - $revoked - $expired, 'revoked' => $revoked, 'expired' => $expired];
    }
}
