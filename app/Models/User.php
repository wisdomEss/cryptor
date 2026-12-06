<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    use HasFactory, Notifiable , SoftDeletes, TwoFactorAuthenticatable;

    protected $table = 'users';

    protected $fillable = [
        'email',
        'username',
        'password',
        'name',
        'phone_number',
        'is_active',
        'two_factor_enabled',
        'role',
        'timezone',
        'language',
        'preferences',
        'last_login',
        'failed_login_attempts',
        'terms_accepted_at',
    ];

    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    protected $casts = [
        'password' => 'hashed',
        'is_active' => 'boolean',
        'two_factor_enabled' => 'boolean',
        'preferences' => 'array',
        'last_login' => 'datetime',
        'terms_accepted_at' => 'datetime',
        'last_password_change' => 'datetime',
        'account_locked_until' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'email_verified_at' => 'datetime',
        'two_factor_confirmed_at' => 'datetime',
    ];

    /**
     * Supprimer un compte révoque toutes ses clés : personne ne peut plus répondre de ses
     * signatures, et une clé révoquée ne peut plus être réimportée ailleurs (sa sauvegarde
     * .p12 ne permet donc pas de signer au nom de la personne partie). Les révocations sont
     * publiées dans la liste de l'AC (KeyPair::booted), qui survit au compte.
     */
    protected static function booted(): void
    {
        static::deleting(function (User $user) {
            $user->keyPairs()->where('is_revoked', false)->each(function (KeyPair $key) {
                $key->update([
                    'is_revoked' => true,
                    'is_active' => false,
                    'is_default' => false,
                    'revoked_at' => now(),
                    'revocation_reason' => 'Account deleted',
                ]);
            });
        });
    }

    // Relations
    public function keyPairs()
    {
        return $this->hasMany(KeyPair::class);
    }

    public function defaultKeyPair()
    {
        return $this->hasOne(KeyPair::class)->where('is_default', true);
    }

    public function filesSigned()
    {
        return $this->hasMany(FileSigned::class, 'uploader_id');
    }

    public function signaturesMade()
    {
        return $this->hasMany(Signature::class, 'signer_id');
    }

    public function verificationsDone()
    {
        return $this->hasMany(SignatureVerification::class, 'verifier_id');
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeAdmin($query)
    {
        return $query->where('role', 'admin');
    }

    // Méthodes utiles
    public function hasKeyPair(): bool
    {
        return $this->keyPairs()->where('is_active', true)->exists();
    }

    /**
     * Langue des e-mails envoyés à ce compte (confirmation d'adresse, réinitialisation du mot
     * de passe...). `null` : pas de choix enregistré, la langue de la requête en cours s'applique.
     */
    public function preferredLocale(): ?string
    {
        return $this->language;
    }
}
