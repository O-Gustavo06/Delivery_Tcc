<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConfirmacaoPagamentoWhatsapp extends Model
{
    protected $table = 'confirmacao_pagamento_whatsapp';
    protected $primaryKey = 'id_confirmacao_pagamento_whatsapp';

    const CREATED_AT = 'dt_cadastro';
    const UPDATED_AT = 'dt_atualizacao';

    protected $fillable = [
        'id_pedido',
        'status',
        'tentativas',
        'ds_resultado',
        'dt_enviado',
    ];

    protected function casts(): array
    {
        return [
            'dt_enviado' => 'datetime',
        ];
    }
}
