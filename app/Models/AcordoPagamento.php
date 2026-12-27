<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Acordo de pagamento (como o da 99): o motorista diz quanto o passageiro pagou
 * em dinheiro e o passageiro confirma. Só depois da confirmação, ou da aprovação
 * da gestão, o que faltou vira dívida do passageiro e a plataforma paga o motorista.
 */
class AcordoPagamento extends Model
{
    protected $table = 'acordos_pagamento';

    public const AGUARDANDO = 'aguardando_passageiro';

    public const CONFIRMADO = 'confirmado';

    public const CONTESTADO = 'contestado';

    public const EM_ANALISE = 'em_analise';

    public const APROVADO = 'aprovado';

    public const RECUSADO = 'recusado';

    /** a gestão precisa decidir: o passageiro discorda ou ignorou o pedido */
    public const PARA_ANALISE = [self::CONTESTADO, self::EM_ANALISE];

    /** vale o que o motorista disse: a diferença pode virar dívida */
    public const VALIDOS = [self::CONFIRMADO, self::APROVADO];

    protected $fillable = [
        'corrida_id', 'motorista_id', 'passageiro_id', 'valor_corrida', 'valor_recebido', 'valor_diferenca',
        'status', 'motivo_sem_confirmacao', 'sem_confirmacao_em', 'respondido_em', 'aplicado_em',
        'analisado_por', 'analisado_em', 'observacao_gestao',
    ];

    protected function casts(): array
    {
        return [
            'valor_corrida' => 'decimal:2',
            'valor_recebido' => 'decimal:2',
            'valor_diferenca' => 'decimal:2',
            'sem_confirmacao_em' => 'datetime',
            'respondido_em' => 'datetime',
            'aplicado_em' => 'datetime',
            'analisado_em' => 'datetime',
        ];
    }

    public function corrida(): BelongsTo
    {
        return $this->belongsTo(Corrida::class);
    }

    public function motorista(): BelongsTo
    {
        return $this->belongsTo(Motorista::class)->withTrashed();
    }

    public function passageiro(): BelongsTo
    {
        return $this->belongsTo(Passageiro::class)->withTrashed();
    }

    /**
     * @return array<string, mixed>
     */
    public function paraApp(): array
    {
        return [
            'id' => $this->id,
            'corrida_id' => $this->corrida_id,
            'status' => $this->status,
            'valor_corrida' => round((float) $this->valor_corrida, 2),
            'valor_recebido' => round((float) $this->valor_recebido, 2),
            'valor_diferenca' => round((float) $this->valor_diferenca, 2),
            'motivo_sem_confirmacao' => $this->motivo_sem_confirmacao,
            'observacao_gestao' => $this->observacao_gestao,
            'aplicado' => $this->aplicado_em !== null,
        ];
    }
}
