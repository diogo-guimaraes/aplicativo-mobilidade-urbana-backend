<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Verificação com PIN: a corrida só começa depois que o motorista digita o
 * código de 4 dígitos que o passageiro vê no app dele. Passageiro e motorista
 * escolhem quando exigir (todas as corridas ou só as noturnas).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('corridas', function (Blueprint $table) {
            $table->string('pin_verificacao', 4)->nullable()->after('pagamento_alterado_em');
            $table->unsignedTinyInteger('pin_tentativas')->default(0)->after('pin_verificacao');
            $table->timestamp('pin_verificado_em')->nullable()->after('pin_tentativas');
            // 'codigo' (o PIN) ou 'telefone' (4 últimos dígitos do telefone do passageiro)
            $table->string('pin_verificado_com', 12)->nullable()->after('pin_verificado_em');
        });

        foreach (['passageiros', 'motoristas'] as $tabela) {
            Schema::table($tabela, function (Blueprint $table) {
                $table->string('pin_verificacao_modo', 12)->default('desativado');
            });
        }
    }

    public function down(): void
    {
        foreach (['passageiros', 'motoristas'] as $tabela) {
            Schema::table($tabela, function (Blueprint $table) {
                $table->dropColumn('pin_verificacao_modo');
            });
        }

        Schema::table('corridas', function (Blueprint $table) {
            $table->dropColumn(['pin_verificacao', 'pin_tentativas', 'pin_verificado_em', 'pin_verificado_com']);
        });
    }
};
