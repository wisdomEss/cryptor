<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Révocation d'un certificat émis par l'AC interne. Écrite quand une clé est révoquée
 * (KeyPair::booted) et jamais supprimée : elle survit à la clé et au compte.
 */
class CertificateRevocation extends Model
{
    protected $fillable = ['serial', 'revoked_at'];

    protected $casts = ['revoked_at' => 'datetime'];
}
