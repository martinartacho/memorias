<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notas_beta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('narracion_id')->constrained('narracions')->cascadeOnDelete();
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->text('contenido');
            $table->boolean('resuelta')->default(false);
            $table->timestamps();

            $table->index(['narracion_id', 'resuelta']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notas_beta');
    }
};
