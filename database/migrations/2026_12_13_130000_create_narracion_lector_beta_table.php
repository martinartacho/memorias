<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('narracion_lector_beta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('narracion_id')->constrained('narracions')->cascadeOnDelete();
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['narracion_id', 'subscriber_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('narracion_lector_beta');
    }
};
