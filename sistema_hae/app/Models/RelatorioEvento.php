<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RelatorioEvento extends Model
{
    protected $fillable = ['acao', 'user_id', 'estado_anterior', 'estado_novo', 'orientacao', 'parecer'];

    public function rotulo(): string
    {
        return match ($this->acao) {
            'envio' => 'Relatório enviado',
            'reenvio' => 'Relatório reenviado',
            'correcao' => 'Correção solicitada',
            'aprovacao' => 'Relatório aprovado',
            'reconciliacao' => 'Etapa histórica conciliada',
            default => $this->acao,
        };
    }

    public function autor()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
