<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Haes extends Model
{
    public const STATUS_PENDENTE = 'pendente';

    public const STATUS_DILIGENCIA = 'com_diligencia';

    public const STATUS_EM_EXECUCAO = 'em_execucao';

    public const STATUS_RELATORIO_ENVIADO = 'relatorio_enviado';

    public const STATUS_FINALIZADA = 'finalizada';

    public const STATUS_RECUSADA = 'recusada';

    public const STATUS_VALIDOS = [
        self::STATUS_PENDENTE,
        self::STATUS_DILIGENCIA,
        self::STATUS_EM_EXECUCAO,
        self::STATUS_RELATORIO_ENVIADO,
        self::STATUS_FINALIZADA,
        self::STATUS_RECUSADA,
    ];

    public const STATUS_QUE_RESERVAM_CARGA = [
        self::STATUS_PENDENTE,
        self::STATUS_DILIGENCIA,
        self::STATUS_EM_EXECUCAO,
        self::STATUS_RELATORIO_ENVIADO,
        self::STATUS_FINALIZADA,
    ];

    public const STATUS_COMPROMETIDOS = [
        self::STATUS_EM_EXECUCAO,
        self::STATUS_RELATORIO_ENVIADO,
        self::STATUS_FINALIZADA,
    ];

    public const CURSOS = [
        'Automação Industrial',
        'Manutenção Industrial',
        'Gestão Empresarial',
        'Gestão da Tecnologia da Informação',
        'Produção Fonográfica',
        'AMS - Análise e Desenvolvimento de Sistemas',
        'AMS - Processos Gerenciais',
    ];

    protected $table = 'haes';

    protected $fillable = [
        'user_id',
        'edital_aceito',
        'edital_referencia',
        'curso',
        'titulo',
        'carga_horaria',
        'resumo',
        'justificativa',
        'resultados_esperados',
        'indicadores',
        'mes_1',
        'mes_2',
        'mes_3',
        'mes_4',
        'mes_5',
        'horarios_hae',
        'status',
        'semestre_id',
        'tipo_hae_id',
        'subtipo_hae_id',
    ];

    protected function casts(): array
    {
        return [
            'edital_aceito' => 'boolean',
            'carga_horaria' => 'integer',
        ];
    }

    public function revisaoProposta(): string
    {
        return hash('sha256', json_encode([$this->id, $this->only($this->getFillable())], JSON_THROW_ON_ERROR));
    }

    public function relatorios()
    {
        return $this->hasMany(Relatorio::class, 'hae_id');
    }

    public function scopeTotaisCarga($query)
    {
        $query->select('semestre_id', 'tipo_hae_id')->selectRaw('COUNT(*) as quantidade');
        foreach (['reservadas' => self::STATUS_QUE_RESERVAM_CARGA, 'comprometidas' => self::STATUS_COMPROMETIDOS] as $coluna => $estados) {
            $marcadores = implode(',', array_fill(0, count($estados), '?'));
            $query->selectRaw("SUM(CASE WHEN status IN ($marcadores) THEN carga_horaria ELSE 0 END) AS $coluna", $estados);
        }

        return $query->groupBy('semestre_id', 'tipo_hae_id');
    }

    public function scopeComEntrega($query)
    {
        return $query->withCount('relatorios')->with(['relatorio' => fn ($query) => $query->select('relatorios.id', 'relatorios.hae_id', 'relatorios.status')]);
    }

    /** O chamador já mantém lock na HAE. Duas linhas bastam para detectar ambiguidade. */
    public function carregarEntregaParaEscrita(): void
    {
        $registros = $this->relatorios()->orderByDesc('id')->limit(2)->lockForUpdate()->get();
        $this->setRelation('relatorio', $registros->first());
        $this->setAttribute('relatorios_count', $registros->count());
        $this->syncOriginalAttribute('relatorios_count');
    }

    public function etapa(): string
    {
        $quantidade = $this->relatorios_count ?? $this->relatorios()->count();
        if ($quantidade > 1 || ($quantidade && $this->relatorio?->status === null)) {
            return 'a_verificar';
        }

        $relatorio = $this->relatorio?->status;

        return match ([$this->status, $relatorio]) {
            [self::STATUS_PENDENTE, null], [self::STATUS_DILIGENCIA, null],
            [self::STATUS_RECUSADA, null], [self::STATUS_EM_EXECUCAO, null] => $this->status,
            [self::STATUS_EM_EXECUCAO, Relatorio::STATUS_ENVIADO],
            [self::STATUS_RELATORIO_ENVIADO, Relatorio::STATUS_ENVIADO] => self::STATUS_RELATORIO_ENVIADO,
            [self::STATUS_EM_EXECUCAO, Relatorio::STATUS_RECUSADO] => 'correcao_solicitada',
            [self::STATUS_FINALIZADA, Relatorio::STATUS_APROVADO] => self::STATUS_FINALIZADA,
            default => 'a_verificar',
        };
    }

    public function rotuloEtapa(): string
    {
        return match ($this->etapa()) {
            self::STATUS_PENDENTE => 'Em análise',
            self::STATUS_DILIGENCIA => 'Em diligência',
            self::STATUS_EM_EXECUCAO => 'Em execução',
            self::STATUS_RELATORIO_ENVIADO => 'Relatório enviado',
            self::STATUS_FINALIZADA => 'Finalizada',
            self::STATUS_RECUSADA => 'Recusada',
            'correcao_solicitada' => 'Correção solicitada',
            default => 'A verificar',
        };
    }

    public function entregaFinal(): string
    {
        return match ($this->etapa()) {
            self::STATUS_RELATORIO_ENVIADO, self::STATUS_FINALIZADA, 'correcao_solicitada' => 'Sim',
            self::STATUS_EM_EXECUCAO => 'Não',
            self::STATUS_PENDENTE, self::STATUS_DILIGENCIA, self::STATUS_RECUSADA => 'Não se aplica',
            default => 'A verificar',
        };
    }

    public function aceitaRelatorio(): bool
    {
        return in_array($this->etapa(), [self::STATUS_EM_EXECUCAO, 'correcao_solicitada'], true);
    }

    public function podeSerVistaPor(User $user): bool
    {
        return match ($user->role) {
            User::ROLE_PROFESSOR => $this->user_id === $user->id
                || $this->relatores()->whereKey($user->id)->exists(),
            User::ROLE_COORDENADOR => $this->curso === $user->curso
                || $this->relatores()->whereKey($user->id)->exists(),
            User::ROLE_DIRECAO => true,
            default => false,
        };
    }

    //  RELACIONAMENTOS

    // HAE pertence a um usuário (professor)
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    // PARECERES (relatores)
    public function pareceres()
    {
        return $this->hasMany(Parecer::class, 'hae_id');
    }

    // DECISÕES (coordenação/direção)
    public function decisoes()
    {
        return $this->hasMany(Decisao::class, 'hae_id');
    }

    public function relatores()
    {
        return $this->belongsToMany(User::class, 'relatores', 'hae_id', 'user_id');
    }

    public function versaoRelatores(): string
    {
        return hash('sha256', $this->relatores->pluck('id')->sort()->implode(','));
    }

    // SEMESTRE
    public function semestre()
    {
        return $this->belongsTo(Semestres::class);
    }

    // RELATORIOS
    public function relatorio()
    {
        return $this->hasOne(Relatorio::class, 'hae_id')->latestOfMany();
    }

    // TIPOS HAE
    public function tipoHae()
    {
        return $this->belongsTo(TipoHae::class);
    }

    public function subtipoHae()
    {
        return $this->belongsTo(SubtipoHae::class);
    }
}
