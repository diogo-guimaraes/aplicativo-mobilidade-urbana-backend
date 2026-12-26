<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('produtos_corridas', function (Blueprint $table) {
            // cartão da chamada no app do motorista: classico (cartão 1) ou simples (cartão 2)
            $table->string('cartao_chamada', 20)->default('classico')->after('descricao');
        });
    }

    public function down(): void
    {
        Schema::table('produtos_corridas', function (Blueprint $table) {
            $table->dropColumn('cartao_chamada');
        });
    }
};
