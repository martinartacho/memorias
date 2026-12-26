<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('serie_descargas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('serie_id')->constrained('series')->cascadeOnDelete();
            $table->foreignId('subscriber_id')->nullable()->constrained('subscribers')->nullOnDelete();
            $table->boolean('completa')->default(false);
            $table->string('origen', 10)->default('web');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['serie_id', 'subscriber_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('serie_descargas');
    }
};
