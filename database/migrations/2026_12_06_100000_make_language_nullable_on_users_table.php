<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `language` valait « fr » par défaut pour tous les comptes, sans que personne l'ait choisi (il
 * n'existait aucun sélecteur de langue). Désormais `null` = pas de choix : la langue du navigateur
 * s'applique. La colonne n'est renseignée qu'à l'inscription ou quand l'utilisateur change de langue.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('language', 10)->nullable()->default(null)->change();
        });

        DB::table('users')->update(['language' => null]);
    }

    public function down(): void
    {
        DB::table('users')->whereNull('language')->update(['language' => 'fr']);

        Schema::table('users', function (Blueprint $table) {
            $table->string('language', 10)->default('fr')->change();
        });
    }
};
