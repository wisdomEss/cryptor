<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Suppression logique des signatures : supprimer une signature effaçait aussi, en cascade,
     * tout le journal de ses vérifications. La ligne reste désormais (le fichier .p7s, lui,
     * disparaît du disque) et le journal d'audit reste rattaché à sa signature.
     */
    public function up(): void
    {
        Schema::table('signatures', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('signatures', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
