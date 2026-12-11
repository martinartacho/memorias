<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('series', function (Blueprint $table) {
            $table->id();
            $table->string('titulo');
            $table->text('sinopsis')->nullable();
            $table->boolean('ordenada')->default(true);
            $table->timestamps();
        });

        Schema::table('narracions', function (Blueprint $table) {
            $table->foreignId('serie_id')->nullable()->after('after_id')->constrained('series')->nullOnDelete();
        });

        $this->convertirCadenasExistentes();
    }

    public function down(): void
    {
        Schema::table('narracions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('serie_id');
        });

        Schema::dropIfExists('series');
    }

    /** Cada cadena de capítulos (after_id) pasa a ser una serie con orden. */
    private function convertirCadenasExistentes(): void
    {
        $todas = DB::table('narracions')->get(['id', 'titulo', 'sinopsis', 'after_id'])->keyBy('id');
        $siguiente = $todas->filter(fn ($n) => $n->after_id)->keyBy('after_id');

        foreach ($todas as $raiz) {
            if ($raiz->after_id || ! $siguiente->has($raiz->id)) {
                continue;
            }

            $titulo = trim((string) preg_replace('/\.?\s*Cap[ií]tulo\s*\d+.*$/iu', '', $raiz->titulo)) ?: $raiz->titulo;
            $serieId = DB::table('series')->insertGetId([
                'titulo' => $titulo,
                'sinopsis' => $raiz->sinopsis,
                'ordenada' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $vistos = [];
            for ($actual = $raiz; $actual && ! isset($vistos[$actual->id]); $actual = $siguiente->get($actual->id)) {
                $vistos[$actual->id] = true;
                DB::table('narracions')->where('id', $actual->id)->update(['serie_id' => $serieId]);
            }
        }
    }
};
