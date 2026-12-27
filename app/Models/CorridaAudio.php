<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CorridaAudio extends Model
{
    public const DISCO = 'corrida_audios';

    protected $table = 'corrida_audios';

    protected $fillable = [
        'corrida_id',
        'motorista_id',
        'sequencia',
        'caminho',
        'mime_type',
        'tamanho_bytes',
        'duracao_segundos',
        'gravado_em',
    ];

    protected function casts(): array
    {
        return [
            'sequencia' => 'integer',
            'tamanho_bytes' => 'integer',
            'duracao_segundos' => 'integer',
            'gravado_em' => 'datetime',
        ];
    }

    public function corrida(): BelongsTo
    {
        return $this->belongsTo(Corrida::class);
    }

    /** O que a gestão recebe; o arquivo em si só sai pela rota autenticada. */
    public function paraGestao(int $ticketId): array
    {
        return [
            'id' => $this->id,
            'sequencia' => $this->sequencia,
            'duracao_segundos' => $this->duracao_segundos,
            'tamanho_bytes' => $this->tamanho_bytes,
            'gravado_em' => $this->gravado_em?->toIso8601String(),
            'url' => '/ajuda/tickets/'.$ticketId.'/corrida/audios/'.$this->id,
        ];
    }
}
