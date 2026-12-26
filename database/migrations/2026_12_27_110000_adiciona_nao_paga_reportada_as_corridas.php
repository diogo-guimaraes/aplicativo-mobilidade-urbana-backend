<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('corridas', function (Blueprint $table) {
            // o motorista avisou, na tela de cobrança, que o passageiro não pagou a corrida em dinheiro
            $table->timestamp('nao_paga_reportada_em')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('corridas', function (Blueprint $table) {
            $table->dropColumn('nao_paga_reportada_em');
        });
    }
};
