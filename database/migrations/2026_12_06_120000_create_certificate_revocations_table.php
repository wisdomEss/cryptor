<?php

use App\Models\KeyPair;
use App\Services\Crypto\CertificateAuthority;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Révocations des certificats émis par l'AC, indépendantes des clés : la liste de
     * révocation était recalculée à partir des clés révoquées, et la suppression d'un compte
     * (qui efface ses clés en cascade) en retirait ses certificats révoqués. Une révocation
     * est définitive : elle ne disparaît plus avec la clé.
     */
    public function up(): void
    {
        Schema::create('certificate_revocations', function (Blueprint $table) {
            $table->id();
            $table->string('serial', 64)->unique();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        // Reprise des révocations existantes.
        $authority = app(CertificateAuthority::class);

        if (! $authority->exists()) {
            return;
        }

        KeyPair::query()
            ->where('is_revoked', true)
            ->whereNotNull('certificate_data')
            ->select(['id', 'certificate_data', 'revoked_at'])
            ->cursor()
            ->each(function (KeyPair $key) use ($authority) {
                $serial = $authority->serialOf($key->certificate_data);

                if ($serial && $authority->isIssuedByCa($key->certificate_data)) {
                    DB::table('certificate_revocations')->insertOrIgnore([
                        'serial' => $serial,
                        'revoked_at' => $key->revoked_at ?? now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificate_revocations');
    }
};
