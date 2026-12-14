<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscribers', function (Blueprint $table) {
            $table->string('nombre', 80)->nullable()->after('email');
            $table->boolean('solo_beta')->default(false)->after('verified_at');
        });

        foreach (['serie_lector_beta', 'narracion_lector_beta'] as $pivot) {
            Schema::table($pivot, function (Blueprint $table) {
                $table->timestamp('caduca_el')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['serie_lector_beta', 'narracion_lector_beta'] as $pivot) {
            Schema::table($pivot, fn (Blueprint $table) => $table->dropColumn('caduca_el'));
        }

        Schema::table('subscribers', fn (Blueprint $table) => $table->dropColumn(['nombre', 'solo_beta']));
    }
};
