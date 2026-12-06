<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * L'étape de « validation » manuelle d'une signature est supprimée : une signature est
 * valide dès sa création (sa validité réelle est établie par la vérification
 * cryptographique). Les signatures restées « en attente » deviennent valides.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('signatures')
            ->whereNull('revoked_at')
            ->whereIn('validation_status', ['pending', 'invalid'])
            ->update(['validation_status' => 'valid', 'is_valid' => true]);
    }

    public function down(): void
    {
        // Irréversible : on ne sait plus quelles signatures étaient en attente.
    }
};
