<?php

namespace App\Services;

use App\Models\AcordoPagamento;
use App\Models\Corrida;
use App\Models\CorridaFinanceiro;
use App\Models\Motorista;
use App\Models\Passageiro;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Acordo de pagamento (como o da 99) para corrida em dinheiro:
 * 1. o motorista informa quanto o passageiro pagou em mãos (0 se nada);
 * 2. o passageiro recebe o pedido e confirma que não pagou, ou pagou só parte;
 * 3. se ele ignorar, o motorista diz o motivo e a gestão analisa;
 * 4. confirmado (ou aprovado pela gestão), a diferença vira dívida do passageiro
 *    com a plataforma, que paga o motorista na hora. Isso acontece quando a corrida
 *    está finalizada: se o acordo for confirmado antes, espera a finalização.
 */
class AcordoPagamentoService
{
    private const TOLERANCIA = 0.009;

    public function __construct(
        private readonly NotificarUsuarioService $notificarUsuario,
        private readonly PagamentoCorridaService $pagamento,
    ) {}

    /** O motorista informa o valor recebido; o passageiro é avisado para confirmar. */
    public function propor(Motorista $motorista, int $corridaId, float $valorRecebido): AcordoPagamento
    {
        $valorRecebido = round(max($valorRecebido, 0.0), 2);

        $acordo = DB::transaction(function () use ($motorista, $corridaId, $valorRecebido) {
            $corrida = Corrida::whereKey($corridaId)->lockForUpdate()->first();

            if ($corrida === null || $corrida->motorista_id !== $motorista->id) {
                throw new RuntimeException('Corrida não encontrada.', 404);
            }

            if ($corrida->metodo_pagamento !== 'dinheiro') {
                throw new RuntimeException('O acordo de pagamento só vale para corrida paga em dinheiro, fora do app.', 422);
            }

            if ($corrida->status_corrida !== 'em_andamento') {
                throw new RuntimeException("A corrida está em '{$corrida->status_corrida}' e o acordo só se faz ao fim da viagem.", 409);
            }

            if ($corrida->passageiro_id === null) {
                throw new RuntimeException('Esta corrida não tem um passageiro com conta no app para confirmar o acordo.', 422);
            }

            $financeiro = CorridaFinanceiro::where('corrida_id', $corrida->id)->first();
            $valorCorrida = round((float) ($financeiro?->valor_pago_passageiro ?? 0), 2);
            $diferenca = round($valorCorrida - $valorRecebido, 2);

            if ($diferenca <= self::TOLERANCIA) {
                throw new RuntimeException('O valor recebido cobre a corrida: confirme o pagamento em vez de abrir um acordo.', 422);
            }

            // vale refazer enquanto a corrida não terminou (o motorista errou o valor)
            return AcordoPagamento::updateOrCreate(['corrida_id' => $corrida->id], [
                'motorista_id' => $motorista->id,
                'passageiro_id' => $corrida->passageiro_id,
                'valor_corrida' => $valorCorrida,
                'valor_recebido' => $valorRecebido,
                'valor_diferenca' => $diferenca,
                'status' => AcordoPagamento::AGUARDANDO,
                'motivo_sem_confirmacao' => null,
                'sem_confirmacao_em' => null,
                'respondido_em' => null,
                'aplicado_em' => null,
                'analisado_por' => null,
                'analisado_em' => null,
                'observacao_gestao' => null,
            ]);
        });

        $this->avisar(
            (int) $acordo->passageiro_id,
            'passageiro',
            'Confirme o pagamento da corrida',
            'O motorista informou que você pagou R$ '.$this->moeda($valorRecebido).' de R$ '.$this->moeda((float) $acordo->valor_corrida).' em dinheiro. Abra o app e confirme.',
            ['acordo_pagamento_id' => (string) $acordo->id],
        );

        return $acordo;
    }

    public function doMotorista(Motorista $motorista, int $corridaId): AcordoPagamento
    {
        $acordo = AcordoPagamento::where('corrida_id', $corridaId)->where('motorista_id', $motorista->id)->first();

        if ($acordo === null) {
            throw new RuntimeException('Acordo de pagamento não encontrado.', 404);
        }

        return $acordo;
    }

    /** O passageiro ignorou o pedido: o motorista explica e a gestão analisa. */
    public function semConfirmacao(Motorista $motorista, int $corridaId, string $motivo): AcordoPagamento
    {
        return DB::transaction(function () use ($motorista, $corridaId, $motivo) {
            $acordo = AcordoPagamento::where('corrida_id', $corridaId)->where('motorista_id', $motorista->id)->lockForUpdate()->first();

            if ($acordo === null) {
                throw new RuntimeException('Acordo de pagamento não encontrado.', 404);
            }

            if (! in_array($acordo->status, [AcordoPagamento::AGUARDANDO, AcordoPagamento::CONTESTADO], true)) {
                throw new RuntimeException('O acordo já foi respondido ou analisado.', 409);
            }

            $acordo->update([
                'status' => AcordoPagamento::EM_ANALISE,
                'motivo_sem_confirmacao' => $motivo,
                'sem_confirmacao_em' => now(),
            ]);

            return $acordo;
        });
    }

    /** O passageiro confirma que não pagou, ou pagou só parte. */
    public function confirmar(Passageiro $passageiro, int $acordoId): AcordoPagamento
    {
        $acordo = $this->responder($passageiro, $acordoId, AcordoPagamento::CONFIRMADO);
        $this->avisar((int) $acordo->motorista_id, 'motorista', 'Passageiro confirmou o acordo', 'O passageiro confirmou o valor que não pagou. A plataforma paga a diferença a você.');
        $this->aplicarSeFinalizada($acordo->id);

        return $acordo->fresh();
    }

    /** O passageiro discorda: a gestão decide. */
    public function contestar(Passageiro $passageiro, int $acordoId): AcordoPagamento
    {
        $acordo = $this->responder($passageiro, $acordoId, AcordoPagamento::CONTESTADO);
        $this->avisar((int) $acordo->motorista_id, 'motorista', 'Passageiro não concordou com o acordo', 'O passageiro discorda do valor informado. A ocorrência será analisada pela equipe.');

        return $acordo;
    }

    public function aprovar(int $acordoId, int $gestorId, ?string $observacao): AcordoPagamento
    {
        $acordo = $this->decidir($acordoId, $gestorId, AcordoPagamento::APROVADO, $observacao);
        $this->avisar((int) $acordo->motorista_id, 'motorista', 'Acordo de pagamento aprovado', 'A equipe aprovou o acordo. A plataforma paga a diferença a você.');
        $this->aplicarSeFinalizada($acordo->id);

        return $acordo->fresh();
    }

    public function recusar(int $acordoId, int $gestorId, ?string $observacao): AcordoPagamento
    {
        $acordo = $this->decidir($acordoId, $gestorId, AcordoPagamento::RECUSADO, $observacao);
        $this->avisar((int) $acordo->motorista_id, 'motorista', 'Acordo de pagamento recusado', 'A equipe não confirmou o não pagamento desta corrida.');

        return $acordo;
    }

    /** Chamado ao finalizar a corrida: um acordo já confirmado vira dívida e adiantamento. */
    public function aoFinalizarCorrida(int $corridaId): void
    {
        $acordo = AcordoPagamento::where('corrida_id', $corridaId)->first();

        if ($acordo !== null) {
            $this->aplicarSeFinalizada($acordo->id);
        }
    }

    /** O que o passageiro ainda precisa responder. */
    public function pendenteDoPassageiro(int $passageiroId): ?AcordoPagamento
    {
        return AcordoPagamento::where('passageiro_id', $passageiroId)
            ->whereIn('status', [AcordoPagamento::AGUARDANDO, AcordoPagamento::EM_ANALISE])
            ->whereNull('aplicado_em')
            ->orderBy('id')
            ->first();
    }

    private function responder(Passageiro $passageiro, int $acordoId, string $novoStatus): AcordoPagamento
    {
        return DB::transaction(function () use ($passageiro, $acordoId, $novoStatus) {
            $acordo = AcordoPagamento::whereKey($acordoId)->lockForUpdate()->first();

            if ($acordo === null || $acordo->passageiro_id !== $passageiro->id) {
                throw new RuntimeException('Acordo de pagamento não encontrado.', 404);
            }

            // depois de o motorista pedir análise o passageiro ainda pode confirmar (encerra a dúvida)
            $respondiveis = $novoStatus === AcordoPagamento::CONFIRMADO
                ? [AcordoPagamento::AGUARDANDO, AcordoPagamento::EM_ANALISE]
                : [AcordoPagamento::AGUARDANDO];

            if (! in_array($acordo->status, $respondiveis, true)) {
                throw new RuntimeException('Este acordo já foi respondido ou analisado.', 409);
            }

            $acordo->update(['status' => $novoStatus, 'respondido_em' => now()]);

            return $acordo;
        });
    }

    private function decidir(int $acordoId, int $gestorId, string $novoStatus, ?string $observacao): AcordoPagamento
    {
        return DB::transaction(function () use ($acordoId, $gestorId, $novoStatus, $observacao) {
            $acordo = AcordoPagamento::whereKey($acordoId)->lockForUpdate()->first();

            if ($acordo === null) {
                throw new RuntimeException('Acordo de pagamento não encontrado.', 404);
            }

            if (! in_array($acordo->status, AcordoPagamento::PARA_ANALISE, true)) {
                throw new RuntimeException('Só se decide um acordo que está em análise.', 409);
            }

            $acordo->update([
                'status' => $novoStatus,
                'analisado_por' => $gestorId,
                'analisado_em' => now(),
                'observacao_gestao' => $observacao,
            ]);

            return $acordo;
        });
    }

    /**
     * Com o acordo válido e a corrida finalizada, a diferença vira dívida do passageiro
     * (PagamentoCorridaService::liquidar) e entra no saldo do motorista como adiantamento.
     */
    private function aplicarSeFinalizada(int $acordoId): void
    {
        $aplicado = DB::transaction(function () use ($acordoId) {
            $acordo = AcordoPagamento::whereKey($acordoId)->lockForUpdate()->first();
            $corrida = $acordo === null ? null : Corrida::whereKey($acordo->corrida_id)->lockForUpdate()->first();

            if ($acordo === null || $corrida === null || $acordo->aplicado_em !== null
                || ! in_array($acordo->status, AcordoPagamento::VALIDOS, true)
                || $corrida->status_corrida !== 'finalizada') {
                return null;
            }

            CorridaFinanceiro::where('corrida_id', $corrida->id)->update([
                'valor_recebido_em_maos' => $acordo->valor_recebido,
                'valor_adiantado_plataforma' => $acordo->valor_diferenca,
            ]);
            $corrida->update(['nao_paga_reportada_em' => now()]);
            $acordo->update(['aplicado_em' => now()]);

            return $corrida;
        });

        if ($aplicado !== null) {
            try {
                $this->pagamento->liquidar($aplicado->fresh());
            } catch (Throwable $erro) {
                Log::warning('Acordo de pagamento aplicado, mas a cobrança do passageiro falhou', ['corrida_id' => $aplicado->id, 'erro' => $erro->getMessage()]);
            }
        }
    }

    /**
     * @param  'motorista'|'passageiro'  $perfil
     * @param  array<string, string>  $dados
     */
    private function avisar(int $perfilId, string $perfil, string $titulo, string $mensagem, array $dados = []): void
    {
        try {
            $this->notificarUsuario->executar($perfilId, $perfil, $titulo, $mensagem, $dados);
        } catch (Throwable $erro) {
            Log::warning('Aviso do acordo de pagamento não enviado', ['perfil' => $perfil, 'erro' => $erro->getMessage()]);
        }
    }

    private function moeda(float $valor): string
    {
        return number_format($valor, 2, ',', '.');
    }
}
