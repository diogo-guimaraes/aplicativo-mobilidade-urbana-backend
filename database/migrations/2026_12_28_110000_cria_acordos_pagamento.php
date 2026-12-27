<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acordos_pagamento', function (Blueprint $table) {
            $table->id();
            $table->foreignId('corrida_id')->unique()->constrained('corridas')->cascadeOnDelete();
            $table->unsignedBigInteger('motorista_id')->index();
            $table->unsignedBigInteger('passageiro_id')->index();
            $table->decimal('valor_corrida', 10, 2);
            // o que o motorista disse ter recebido em mãos e o que faltou (o passageiro passa a dever)
            $table->decimal('valor_recebido', 10, 2);
            $table->decimal('valor_diferenca', 10, 2);
            // aguardando_passageiro, confirmado, contestado, em_analise, aprovado, recusado
            $table->string('status', 30)->default('aguardando_passageiro')->index();
            // o passageiro ignorou a confirmação: o motorista explica o motivo e a gestão analisa
            $table->text('motivo_sem_confirmacao')->nullable();
            $table->timestamp('sem_confirmacao_em')->nullable();
            $table->timestamp('respondido_em')->nullable();
            // quando a diferença virou dívida do passageiro e adiantamento ao motorista
            $table->timestamp('aplicado_em')->nullable();
            $table->unsignedBigInteger('analisado_por')->nullable();
            $table->timestamp('analisado_em')->nullable();
            $table->text('observacao_gestao')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acordos_pagamento');
    }
};
