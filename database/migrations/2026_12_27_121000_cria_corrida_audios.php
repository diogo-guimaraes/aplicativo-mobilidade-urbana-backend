<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Central de Segurança: o app do motorista grava a corrida em trechos
        // curtos (para não perder tudo se o app cair) e envia cada um
        Schema::create('corrida_audios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('corrida_id')->constrained('corridas')->cascadeOnDelete();
            $table->foreignId('motorista_id')->constrained('motoristas')->cascadeOnDelete();
            // ordem do trecho na corrida; reenviar o mesmo número não duplica
            $table->unsignedInteger('sequencia');
            $table->string('caminho');
            $table->string('mime_type', 60);
            $table->unsignedInteger('tamanho_bytes');
            $table->unsignedInteger('duracao_segundos')->nullable();
            $table->timestamp('gravado_em')->nullable();
            $table->timestamps();

            $table->unique(['corrida_id', 'sequencia']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('corrida_audios');
    }
};
