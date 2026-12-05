<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class RelatorioArquivo extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'relatorio_arquivos';

    protected $fillable = [
        'relatorio_id',
        'caminho',
        'nome_original',
        'tipo',
    ];

    // 🔗 relacionamento com Relatorio
    public function relatorio()
    {
        return $this->belongsTo(Relatorio::class);
    }
}
