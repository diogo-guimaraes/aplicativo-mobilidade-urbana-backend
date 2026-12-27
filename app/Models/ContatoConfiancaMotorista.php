<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContatoConfiancaMotorista extends Model
{
    protected $table = 'contatos_confianca_motorista';

    // quantos contatos cada motorista pode ter (como na 99)
    public const LIMITE = 5;

    protected $fillable = ['motorista_id', 'nome', 'telefone'];

    public function motorista(): BelongsTo
    {
        return $this->belongsTo(Motorista::class);
    }
}
