<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Central de Segurança: quem o motorista avisa quando compartilha a corrida
        Schema::create('contatos_confianca_motorista', function (Blueprint $table) {
            $table->id();
            $table->foreignId('motorista_id')->constrained('motoristas')->cascadeOnDelete();
            $table->string('nome', 80);
            $table->string('telefone', 20);
            $table->timestamps();

            $table->unique(['motorista_id', 'telefone']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contatos_confianca_motorista');
    }
};
