<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Semestres extends Model
{
    protected $fillable = ['nome', 'data_inicio', 'data_fim', 'ativo', 'edital_referencia'];

    protected function casts(): array
    {
        return [
            'data_inicio' => 'date',
            'data_fim' => 'date',
            'ativo' => 'boolean',
        ];
    }

    public function correspondeAoEdital(mixed $semestre, mixed $referencia): bool
    {
        return is_scalar($semestre) && (string) $semestre === (string) $this->id
            && $referencia === $this->edital_referencia;
    }

    // relacionamento

    public function haes()
    {
        return $this->hasMany(Haes::class);
    }
}
