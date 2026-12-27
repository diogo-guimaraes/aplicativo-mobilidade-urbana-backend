<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('corrida_financeiros', function (Blueprint $table) {
            // corrida paga por fora do app (dinheiro): o que o motorista disse ter recebido em mãos
            $table->decimal('valor_recebido_em_maos', 10, 2)->nullable();
            // o que a plataforma pagou antecipado ao motorista e o passageiro passa a dever a ela
            $table->decimal('valor_adiantado_plataforma', 10, 2)->default(0);
            // troco que o motorista mandou online, do saldo dele para o crédito do passageiro
            $table->decimal('troco_online_valor', 10, 2)->default(0);
        });

        Schema::table('corridas', function (Blueprint $table) {
            $table->timestamp('troco_online_em')->nullable();
        });

        // corridas já reportadas como não pagas: nada foi recebido em mãos e o valor inteiro vira adiantamento
        DB::table('corrida_financeiros')
            ->whereIn('corrida_id', DB::table('corridas')->whereNotNull('nao_paga_reportada_em')->select('id'))
            ->update([
                'valor_recebido_em_maos' => 0,
                'valor_adiantado_plataforma' => DB::raw('valor_pago_passageiro'),
            ]);
    }

    public function down(): void
    {
        Schema::table('corridas', function (Blueprint $table) {
            $table->dropColumn('troco_online_em');
        });

        Schema::table('corrida_financeiros', function (Blueprint $table) {
            $table->dropColumn(['valor_recebido_em_maos', 'valor_adiantado_plataforma', 'troco_online_valor']);
        });
    }
};
