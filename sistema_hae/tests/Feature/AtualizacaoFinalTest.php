<?php

namespace Tests\Feature;

use App\Models\Haes;
use App\Models\Parecer;
use App\Models\Relatorio;
use App\Models\Semestres;
use App\Models\TipoHae;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AtualizacaoFinalTest extends TestCase
{
    use RefreshDatabase;

    private User $autor;

    private User $direcao;

    private Semestres $semestre;

    private TipoHae $tipo;

    private array $dados = ['titulo' => 'Conclusão', 'sumario' => 'Atividade concluída', 'resultados_texto' => 'Resultados'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->autor = User::factory()->create(['role' => 'professor']);
        $this->direcao = User::factory()->create(['role' => 'direcao']);
        $this->semestre = Semestres::create(['nome' => '2026/2', 'data_inicio' => '2026-08-01', 'data_fim' => '2026-12-20', 'ativo' => true]);
        $this->tipo = TipoHae::create(['nome' => 'Extensão', 'ativo' => true, 'limite' => 200]);
    }

    private function hae(string $estado = Haes::STATUS_EM_EXECUCAO): Haes
    {
        return Haes::create(['user_id' => $this->autor->id, 'semestre_id' => $this->semestre->id,
            'tipo_hae_id' => $this->tipo->id, 'titulo' => 'Projeto', 'resumo' => 'Síntese',
            'justificativa' => 'Motivo', 'carga_horaria' => 4, 'edital_aceito' => true,
            'curso' => Haes::CURSOS[0], 'status' => $estado]);
    }

    private function relatorio(Haes $hae, string $status): Relatorio
    {
        return $hae->relatorios()->create($this->dados + ['status' => $status]);
    }

    private function campoOculto(string $html, string $nome): string
    {
        $doc = new \DOMDocument;
        $doc->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $valor = (new \DOMXPath($doc))->evaluate("string(//input[@name='$nome']/@value)");
        $this->assertNotSame('', $valor);

        return $valor;
    }

    public function test_conflito_reabre_relatorio_vigente_sem_associar_rascunho_a_nova_versao(): void
    {
        $hae = $this->hae();
        $editar = route('relatorio.create', $hae);
        $enviar = route('relatorio.store', $hae);
        $campos = ['hae_formulario' => (string) $hae->id] + $this->dados;
        $this->actingAs($this->autor)->post($enviar, $campos)->assertSessionHasNoErrors();
        $rel = $hae->fresh()->relatorio;
        $indicador = $rel->resultados()->create(['campo' => 'Oficinas', 'previsto' => 22, 'realizado' => 19]);
        $devolver = route('relatorio.reprovar', $rel);
        $this->actingAs($this->direcao)->post($devolver)->assertSessionHasNoErrors();
        $aba = $this->actingAs($this->autor)->get($editar)->assertOk();
        $versaoAntiga = $this->campoOculto($aba->getContent(), 'versao');
        $this->post($enviar, ['sumario' => 'Versão conferida', 'versao' => $versaoAntiga] + $campos)->assertSessionHasNoErrors();
        $this->actingAs($this->direcao)->post($devolver, ['versao' => $rel->eventos()->max('id')])->assertSessionHasNoErrors();
        $eventos = $rel->eventos()->count();
        $this->actingAs($this->autor)->from($editar)->post($enviar, ['sumario' => 'Rascunho antigo', 'versao' => $versaoAntiga,
            'indicadores' => [$indicador->id => ['previsto' => '52', 'realizado' => '51']]] + $campos)
            ->assertRedirect($editar)->assertSessionHasErrors('relatorio');
        $this->get($editar)->assertOk()->assertSee('Versão conferida')->assertSee('Rascunho antigo')
            ->assertSee('Previsto: 22')->assertSee('Realizado: 19')->assertSee('Previsto: 52')->assertSee('Realizado: 51')
            ->assertDontSee('name="versao"', false)->assertSee('Abrir edição atual');
        $this->assertSame($eventos, $rel->eventos()->count());
        $this->assertEquals(19, $indicador->fresh()->realizado);
        $atual = $this->get($editar)->assertSee('Versão conferida')->assertDontSee('Rascunho antigo');
        $versao = $this->campoOculto($atual->getContent(), 'versao');
        $this->assertNotSame($versaoAntiga, $versao);
        $this->post($enviar, ['titulo' => '', 'sumario' => 'Texto revisado', 'versao' => $versao] + $campos)->assertSessionHasErrors('titulo');
        $this->get($editar)->assertSee('Texto revisado')->assertSee('name="versao"', false);
        $this->post($enviar, ['sumario' => 'Texto revisado', 'versao' => $versao] + $campos)->assertSessionHasNoErrors();
        $this->assertSame('Texto revisado', $rel->fresh()->sumario);
        $this->assertSame($eventos + 1, $rel->eventos()->count());
    }

    public function test_decisao_confere_conteudo_exibido_mesmo_no_mesmo_segundo(): void
    {
        $this->freezeTime();
        $hae = $this->hae('pendente');
        $rota = route('direcao.decisao', $hae);
        $detalhe = route('hae.show', $hae);
        $original = $this->actingAs($this->direcao)->get($detalhe)->assertSee('4h');
        $versao = $this->campoOculto($original->getContent(), 'revisao_proposta');
        $this->post($rota, ['acao' => 'diligencia', 'revisao_proposta' => $versao])->assertSessionHasNoErrors();
        $this->actingAs($this->autor)->put(route('hae.update', $hae), [
            'titulo' => $hae->titulo, 'tipo_hae_id' => $this->tipo->id, 'edital' => '1',
            'curso' => $hae->curso, 'carga_horaria' => 7, 'resumo' => $hae->resumo, 'justificativa' => $hae->justificativa,
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->direcao);
        foreach (['aprovada', 'diligencia', 'recusada'] as $acao) {
            $this->post($rota, ['acao' => $acao, 'revisao_proposta' => $versao])->assertSessionHasErrors('revisao_proposta');
        }
        $this->post($rota, ['acao' => 'aprovada'])->assertSessionHasErrors('revisao_proposta');
        $this->assertDatabaseCount('decisoes', 1);
        $this->assertSame('pendente', $hae->fresh()->status);
        $this->assertEquals(0, Haes::totaisCarga()->first()->comprometidas);
        $revisada = $this->get($detalhe)->assertSee('7h');
        $this->post($rota, ['acao' => 'aprovada', 'revisao_proposta' => $this->campoOculto($revisada->getContent(), 'revisao_proposta')])->assertSessionHasNoErrors();
        $this->assertEquals(7, Haes::totaisCarga()->first()->comprometidas);
    }

    public function test_trocas_de_edital_e_periodo_exigem_novo_aceite_e_preservam_proposta(): void
    {
        $this->actingAs($this->autor);
        $form = route('hae.create');
        $rota = route('hae.store');
        $dados = ['tipo_hae_id' => $this->tipo->id, 'edital' => '1', 'curso' => Haes::CURSOS[0],
            'titulo' => 'Rascunho preservado', 'carga_horaria' => 4, 'resumo' => 'Resumo', 'justificativa' => 'Motivo'];
        $this->semestre->update(['edital_referencia' => 'Edital A']);
        $this->get($form)->assertSee('Edital A');
        $this->semestre->update(['edital_referencia' => 'Edital B']);
        foreach ([[], ['semestre_exibido' => $this->semestre->id, 'edital_exibido' => 'Edital A']] as $contexto) {
            $this->from($form)->post($rota, $contexto + $dados)->assertRedirect($form)->assertSessionHasErrors('edital');
            $this->get($form)->assertSee('Edital B')->assertSee('Rascunho preservado')->assertDontSee('value="1" selected>Li', false);
        }
        $this->semestre->update(['ativo' => false]);
        $novo = Semestres::create(['nome' => '2027/1', 'data_inicio' => '2027-01-01', 'data_fim' => '2027-06-30', 'ativo' => true, 'edital_referencia' => 'Edital B']);
        $this->post($rota, ['semestre_exibido' => $this->semestre->id, 'edital_exibido' => 'Edital B'] + $dados)->assertSessionHasErrors('edital');
        $pagina = $this->get($form)->assertSee('Rascunho preservado')->assertDontSee('value="1" selected>Li', false);
        $this->assertSame((string) $novo->id, $this->campoOculto($pagina->getContent(), 'semestre_exibido'));
        $this->assertDatabaseCount('haes', 0);
        $this->post($rota, ['semestre_exibido' => $novo->id, 'edital_exibido' => 'Edital B'] + $dados)->assertSessionHasNoErrors();
        $novo->update(['edital_referencia' => null]);
        $this->post($rota, ['semestre_exibido' => $novo->id, 'edital_exibido' => null] + $dados)->assertSessionHasNoErrors();
        $this->assertSame(['Edital B', null], Haes::orderBy('id')->pluck('edital_referencia')->all());
    }

    private function conferirHoras(): void
    {
        $total = Haes::totaisCarga()->first();
        $this->assertEquals(4, $total->reservadas);
        $this->assertEquals(4, $total->comprometidas);
    }

    public function test_pdf_da_proposta_sem_subtipo_usa_rotulo_factual(): void
    {
        $hae = $this->hae('pendente');
        $this->assertStringContainsString('Sem subtipo informado', view('hae.pdf', compact('hae'))->render());
        $pdf = $this->actingAs($this->autor)->get(route('hae.pdf', $hae))->assertOk()->assertDownload();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    public function test_login_com_protecao_csrf_e_cookie_no_subdiretorio(): void
    {
        // Ativa o middleware HTTP real após o bootstrap do banco isolado de teste.
        $this->app->detectEnvironment(fn () => 'homologacao');
        config(['session.secure' => true, 'session.path' => '/hae']);
        $usuario = User::factory()->create(['role' => 'professor', 'password' => 'credencial-ficticia']);
        $campos = ['email' => $usuario->email, 'password' => 'credencial-ficticia'];
        $this->post(route('login.authenticate', 'professor'), $campos)->assertStatus(419);
        $this->assertGuest();
        $token = bin2hex(random_bytes(20));
        $resposta = $this->withSession(['_token' => $token])
            ->post(route('login.authenticate', 'professor'), $campos + ['_token' => $token]);
        $resposta->assertRedirect(route('professor'));
        $cookie = $resposta->getCookie(config('session.cookie'), false);
        $this->assertSame('/hae', $cookie->getPath());
        $this->assertTrue($cookie->isSecure() && $cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
    }

    public function test_credencial_existente_abre_sessao_e_logout_invalida_acesso(): void
    {
        $professor = User::factory()->create(['role' => 'professor', 'password' => 'anterior']);
        $hash = $professor->password;
        $this->post(route('login.authenticate', 'professor'), ['email' => $professor->email, 'password' => 'anterior'])
            ->assertRedirect(route('professor'));
        $this->assertAuthenticatedAs($professor);
        $this->assertSame($hash, $professor->fresh()->password);
        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();
        $this->get(route('professor'))->assertRedirect(route('login'));
    }

    public function test_entrega_correcao_reenvio_e_aprovacao_preservam_horas_e_historico(): void
    {
        Storage::fake('local');
        $hae = $this->hae();
        $rota = route('relatorio.store', $hae);
        $this->actingAs($this->autor)->get(route('relatorio.create', $hae))->assertOk();
        $this->assertDatabaseCount('relatorios', 0);
        $this->conferirHoras();
        $this->post($rota, $this->dados + [
            'resultados' => ['oficinas' => ['previsto' => 2, 'realizado' => 3]],
            'arquivo_principal' => UploadedFile::fake()->createWithContent('entrega.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertSessionHasNoErrors();
        $rel = $hae->fresh()->relatorio;
        $arquivo = $rel->arquivos()->firstOrFail();
        Storage::disk('local')->assertExists($arquivo->caminho);
        $this->assertSame('relatorio_enviado', $hae->fresh()->status);
        $this->conferirHoras();
        $this->post($rota, $this->dados)->assertStatus(422);
        $this->actingAs($this->direcao)->post(route('relatorio.reprovar', $rel), ['orientacao' => 'Detalhar o resultado.'])->assertSessionHas('sucesso');
        $this->post(route('relatorio.reprovar', $rel))->assertStatus(422);
        $this->conferirHoras();
        $this->actingAs($this->autor)->get(route('hae.show', $hae))->assertSee('Detalhar o resultado.')->assertSee('Correção solicitada');
        $versao = $rel->eventos()->max('id');
        $this->post($rota, $this->dados + ['versao' => $versao])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('relatorio_resultados', ['campo' => 'oficinas', 'realizado' => 3]);
        $this->assertNull($arquivo->fresh()->deleted_at);
        $this->conferirHoras();
        $aprovacao = route('relatorio.aprovar', $rel);
        $detalhe = route('hae.show', $hae);
        $historico = $rel->eventos()->get()->toArray();
        $parecer = "Entrega aprovada.\nResultados apresentados em <em>destaque</em>.";
        $instante = $this->freezeSecond();
        $this->actingAs($this->direcao)->get($detalhe)->assertSee('Parecer da Direção (opcional)');
        $this->post($aprovacao, ['versao' => $versao, 'parecer' => $parecer])->assertSessionHasErrors('relatorio');
        $dadosAprovacao = ['versao' => $rel->eventos()->max('id'), 'parecer' => $parecer];
        $this->from($detalhe)->post($aprovacao, $dadosAprovacao)->assertSessionHas('sucesso');
        $this->post($aprovacao, array_replace($dadosAprovacao, ['parecer' => 'Outra decisão']))->assertUnprocessable();
        $this->assertSame('finalizada', $hae->fresh()->status);
        $this->assertSame(Relatorio::STATUS_APROVADO, $rel->fresh()->status);
        $this->assertSame('Sim', $hae->fresh()->entregaFinal());
        $this->assertSame(['envio', 'correcao', 'reenvio', 'aprovacao'], $rel->eventos()->pluck('acao')->all());
        $this->assertSame($historico, $rel->eventos()->limit(3)->get()->toArray());
        $this->assertDatabaseHas('relatorio_eventos', [
            'relatorio_id' => $rel->id,
            'acao' => 'aprovacao',
            'user_id' => $this->direcao->id,
            'parecer' => $parecer,
            'orientacao' => null,
            'created_at' => $instante->toDateTimeString(),
        ]);
        $this->actingAs($this->autor)->get($detalhe)->assertOk()
            ->assertSee('Histórico do relatório #'.$rel->id)
            ->assertSee('Relatório aprovado')
            ->assertSee($this->direcao->name)
            ->assertSee($instante->format('d/m/Y H:i'))
            ->assertSee($parecer)
            ->assertDontSee($parecer, false);
        $this->actingAs(User::factory()->create())->get($detalhe)->assertForbidden();
        $this->conferirHoras();
    }

    public function test_parecer_de_aprovacao_e_opcional_e_valida_tipo_tamanho_e_permissao(): void
    {
        $hae = $this->hae(Haes::STATUS_RELATORIO_ENVIADO);
        $relatorio = $this->relatorio($hae, Relatorio::STATUS_ENVIADO);
        $detalhe = route('hae.show', $hae);
        $aprovacao = route('relatorio.aprovar', $relatorio);

        $this->actingAs($this->autor)->get($detalhe)->assertOk()->assertDontSee('Parecer da Direção (opcional)');
        $this->post($aprovacao, ['parecer' => 'Parecer sem autorização'])->assertForbidden();
        $this->actingAs($this->direcao)->from($detalhe)
            ->post($aprovacao, ['parecer' => ['inválido']])->assertSessionHasErrors(['parecer' => 'O parecer deve ser um texto.']);
        $this->get($detalhe)->assertOk()->assertSee('O parecer deve ser um texto.');
        $this->post($aprovacao, ['parecer' => str_repeat('á', 10001)])
            ->assertSessionHasErrors(['parecer' => 'O parecer deve conter no máximo 10000 caracteres.']);
        $this->assertDatabaseCount('relatorio_eventos', 0);
        $this->assertSame(Relatorio::STATUS_ENVIADO, $relatorio->fresh()->status);
        $this->assertSame(Haes::STATUS_RELATORIO_ENVIADO, $hae->fresh()->status);

        $this->post($aprovacao)->assertSessionHas('sucesso');
        $this->assertDatabaseHas('relatorio_eventos', [
            'relatorio_id' => $relatorio->id, 'acao' => 'aprovacao', 'user_id' => $this->direcao->id, 'parecer' => null,
        ]);
    }

    public function test_relatorio_antigo_aprovado_continua_visivel_sem_inventar_historico(): void
    {
        $hae = $this->hae(Haes::STATUS_FINALIZADA);
        $relatorio = $this->relatorio($hae, Relatorio::STATUS_APROVADO);

        $this->actingAs($this->direcao)->get(route('hae.show', $hae))
            ->assertOk()->assertSee($relatorio->titulo)->assertSee('Finalizada')->assertDontSee('Histórico do relatório');
        $this->post(route('relatorio.aprovar', $relatorio), ['parecer' => 'Registro retroativo'])->assertUnprocessable();
        $this->assertDatabaseCount('relatorio_eventos', 0);
        $this->assertSame(Relatorio::STATUS_APROVADO, $relatorio->fresh()->status);
    }

    public function test_falha_ao_finalizar_hae_reverte_aprovacao_e_parecer(): void
    {
        $hae = $this->hae(Haes::STATUS_RELATORIO_ENVIADO);
        $relatorio = $this->relatorio($hae, Relatorio::STATUS_ENVIADO);
        Haes::updated(fn () => throw new \RuntimeException('Falha simulada ao finalizar a HAE.'));

        $this->actingAs($this->direcao)->post(route('relatorio.aprovar', $relatorio), ['parecer' => 'Entrega aprovada.'])
            ->assertServerError();
        $this->assertSame(Haes::STATUS_RELATORIO_ENVIADO, $hae->fresh()->status);
        $this->assertSame(Relatorio::STATUS_ENVIADO, $relatorio->fresh()->status);
        $this->assertDatabaseCount('relatorio_eventos', 0);
    }

    public function test_substituicao_explicita_arquiva_metadados_e_mantem_documento_fisico(): void
    {
        Storage::fake('local');
        $hae = $this->hae();
        $rel = $this->relatorio($hae, 'reprovado');
        $antigo = $rel->arquivos()->create(['caminho' => 'relatorios/antigo.pdf', 'tipo' => 'principal']);
        Storage::disk('local')->put($antigo->caminho, 'histórico');
        $this->actingAs($this->autor)->post(route('relatorio.store', $hae), $this->dados + [
            'arquivo_principal' => UploadedFile::fake()->createWithContent('novo.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertSessionHasNoErrors();
        $this->assertSoftDeleted($antigo);
        $this->assertCount(1, $rel->arquivos()->get());
        Storage::disk('local')->assertExists($antigo->caminho);
        $this->get(route('arquivo.download', $antigo))->assertNotFound();
    }

    public function test_falha_de_storage_e_rollback_nao_confirmam_envio_incompleto(): void
    {
        $hae = $this->hae();
        $falha = \Mockery::mock(FilesystemAdapter::class);
        $falha->shouldReceive('putFileAs')->once()->andReturn(false);
        $falha->shouldReceive('delete')->once()->andReturn(true);
        Storage::set('local', $falha);
        $dados = $this->dados + ['arquivo_principal' => UploadedFile::fake()->createWithContent('novo.pdf', "%PDF-1.4\n%%EOF")];
        $this->actingAs($this->autor)->post(route('relatorio.store', $hae), $dados)->assertSessionHasErrors('arquivos');
        $this->assertDatabaseCount('relatorios', 0);
        $this->assertSame('em_execucao', $hae->fresh()->status);

        Storage::fake('local');
        $this->post(route('relatorio.store', $hae), $dados + ['remover_arquivos' => [1234]])->assertSessionHasErrors('remover_arquivos');
        Storage::disk('local')->assertDirectoryEmpty('relatorios');
        $this->assertDatabaseCount('relatorio_eventos', 0);
    }

    public function test_diagnostico_e_conversao_idempotente_so_alteram_pares_inequivocos(): void
    {
        $legada = $this->hae();
        $this->relatorio($legada, 'enviado');
        $ambigua = $this->hae();
        $antigo = $this->relatorio($ambigua, 'enviado');
        $this->relatorio($ambigua, 'aprovado');
        $this->relatorio($this->hae(), 'pendente');
        $this->relatorio($this->hae('finalizada'), 'aprovado');
        $this->relatorio($this->hae(), 'reprovado');
        $this->hae('desconhecido');
        $this->actingAs($this->direcao)->post(route('relatorio.aprovar', $antigo))->assertStatus(422);
        $antes = Haes::totaisCarga()->first()->toArray();
        $this->artisan('hae:diagnosticar --lote=1')->expectsOutputToContain('Alteradas: 0 | Pendências: 3')->assertSuccessful();
        $this->assertDatabaseCount('relatorio_eventos', 0);
        $this->artisan('hae:diagnosticar', ['--aplicar' => true, '--de-id' => $ambigua->id, '--ate-id' => $ambigua->id])
            ->expectsOutputToContain('Alteradas: 0')->assertSuccessful();
        $this->artisan('hae:diagnosticar --de-id=3 --ate-id=2')->assertExitCode(2);
        $this->artisan('hae:diagnosticar --aplicar --lote=2')->expectsOutputToContain('Alteradas: 1 | Pendências: 3')->assertSuccessful();
        $this->artisan('hae:diagnosticar --aplicar')->expectsOutputToContain('Alteradas: 0')->assertSuccessful();
        $this->assertSame('relatorio_enviado', $legada->fresh()->status);
        $this->assertSame('em_execucao', $ambigua->fresh()->status);
        $this->assertSame($antes, Haes::totaisCarga()->first()->toArray());
        $this->assertDatabaseCount('relatorios', 6);
        $this->assertDatabaseCount('relatorio_eventos', 1);
    }

    public function test_inventario_privado_considera_arquivados_ausentes_e_sem_vinculo(): void
    {
        $disco = Storage::fake('local');
        $relatorio = $this->relatorio($this->hae(), 'enviado');
        $anterior = $relatorio->arquivos()->create(['tipo' => 'principal', 'caminho' => 'relatorios/anterior.pdf']);
        $disco->put($anterior->caminho, 'ficticio');
        $anterior->delete();
        $ausente = $relatorio->arquivos()->create(['tipo' => 'principal', 'caminho' => 'relatorios/ausente.pdf']);
        $disco->put('relatorios/sem-vinculo.pdf', 'ficticio');
        $this->artisan('hae:diagnosticar --arquivos --lote=1')
            ->expectsOutputToContain('Arquivo ausente #'.$ausente->id)
            ->expectsOutputToContain('Arquivo físico sem vínculo: relatorios/sem-vinculo.pdf')
            ->expectsOutputToContain('Pendências: 2')->assertSuccessful();
        $disco->assertExists([$anterior->caminho, 'relatorios/sem-vinculo.pdf']);
    }

    public function test_formulario_preserva_referencia_do_edital_e_valida_texto_multibyte(): void
    {
        $this->semestre->update(['edital_referencia' => 'Referência fictícia']);
        $dados = ['tipo_hae_id' => $this->tipo->id, 'edital' => '1', 'curso' => Haes::CURSOS[0],
            'titulo' => 'Teste', 'carga_horaria' => 4, 'resumo' => 'Resumo', 'justificativa' => 'Motivo',
            'semestre_exibido' => $this->semestre->id, 'edital_exibido' => 'Referência fictícia'];
        $this->actingAs($this->autor)->get(route('hae.create'))->assertSee('Referência fictícia');
        $this->post(route('hae.store'), array_replace($dados, ['edital_exibido' => 'Anterior']))->assertSessionHasErrors('edital');
        $this->post(route('hae.store'), array_replace($dados, ['resumo' => str_repeat('á', 32768)]))->assertSessionHasErrors('resumo');
        $this->assertDatabaseCount('haes', 0);
        $this->post(route('hae.store'), $dados)->assertSessionHasNoErrors();
        $this->semestre->update(['edital_referencia' => 'Outra referência']);
        $this->assertDatabaseHas('haes', ['edital_referencia' => 'Referência fictícia']);
    }

    public function test_planilha_real_preserva_contrato_e_classifica_todos_os_pares(): void
    {
        $esperados = [];
        foreach ([['pendente', null, 'Não se aplica'], ['com_diligencia', null, 'Não se aplica'], ['recusada', null, 'Não se aplica'],
            ['em_execucao', null, 'Não'], ['em_execucao', 'reprovado', 'Sim'], ['em_execucao', 'enviado', 'Sim'],
            ['relatorio_enviado', 'enviado', 'Sim'], ['finalizada', 'aprovado', 'Sim'], ['finalizada', null, 'A verificar'],
            ['em_execucao', 'pendente', 'A verificar']] as [$haeStatus,$relStatus,$valor]) {
            $hae = $this->hae($haeStatus);
            $hae->update(['titulo' => '=Teste', 'resumo' => str_repeat('A', 33000),
                'mes_1' => '1E3', 'mes_2' => '00123', 'mes_3' => '123456789012345678901234']);
            if ($relStatus) {
                $this->relatorio($hae, $relStatus);
            }
            $esperados[$hae->id] = $valor;
        }
        $resposta = $this->actingAs($this->direcao)->get(route('direcao.exportarcsv'))->assertDownload('relatorio_HAEs_2026-2.xlsx');
        $livro = IOFactory::load($resposta->baseResponse->getFile()->getPathname());
        $aba = $livro->getActiveSheet();
        $this->assertSame('HAEs', $aba->getTitle());
        $this->assertSame('A2', $aba->getFreezePane());
        $this->assertSame('A1:Y11', $aba->getAutoFilter()->getRange());
        $this->assertSame('Atualizado em', $aba->getCell('X1')->getValue());
        $this->assertSame('Relatório final enviado?', $aba->getCell('Y1')->getValue());
        for ($linha = 2; $linha <= 11; $linha++) {
            $id = $aba->getCell("A$linha");
            $this->assertSame('n', $id->getDataType());
            $this->assertSame('s', $aba->getCell("K$linha")->getDataType());
            $this->assertSame("'=Teste", $aba->getCell("K$linha")->getValue());
            foreach (['R' => '1E3', 'S' => '00123', 'T' => '123456789012345678901234'] as $coluna => $literal) {
                $this->assertSame('s', $aba->getCell($coluna.$linha)->getDataType());
                $this->assertSame($literal, $aba->getCell($coluna.$linha)->getValue());
            }
            $this->assertStringEndsWith('Texto integral disponível na HAE.', $aba->getCell("M$linha")->getValue());
            $this->assertSame($esperados[$id->getValue()], $aba->getCell("Y$linha")->getValue());
        }
        $livro->disconnectWorksheets();
    }

    public function test_historico_de_relator_ou_parecer_impede_exclusao(): void
    {
        $hae = $this->hae('pendente');
        $relator = User::factory()->create(['role' => 'professor']);
        $hae->relatores()->attach($relator);
        $this->actingAs($this->direcao)->delete(route('direcao.professores.destroy', $relator))->assertSessionHas('error');
        $this->actingAs($relator)->post(route('parecer.store', $hae), ['comentario' => 'Análise'])->assertSessionHas('sucesso');
        $this->post(route('parecer.store', $hae), ['comentario' => 'Outra'])->assertSessionHas('erro');
        $hae->relatores()->detach($relator);
        $this->actingAs($this->direcao)->delete(route('direcao.professores.destroy', $relator))->assertSessionHas('error');
        $this->assertSame(1, Parecer::count());
        $this->assertNotNull($relator->fresh());
    }

    public function test_atribuicoes_nao_sobrescrevem_edicao_concorrente(): void
    {
        $hae = $this->hae('pendente');
        $versao = $hae->versaoRelatores();
        $this->actingAs($this->direcao)->post(route('direcao.relatores.update', $hae), ['versao_relatores' => $versao, 'relatores' => [$this->autor->id]])->assertSessionHas('sucesso');
        $this->post(route('direcao.relatores.update', $hae), ['versao_relatores' => $versao, 'relatores' => []])->assertSessionHasErrors('relatores');
        $this->assertTrue($hae->relatores()->whereKey($this->autor->id)->exists());
    }

    public function test_bootstrap_preserva_conta_existente_e_aceita_exatamente_seis_caracteres_para_nova_conta(): void
    {
        $env = Env::getRepository();
        $valores = ['SEED_DIRECAO_EMAIL' => $this->autor->email, 'SEED_DIRECAO_PASSWORD' => 'abc123'];
        $senha = $this->autor->password;
        try {
            foreach ($valores as $chave => $valor) {
                $env->set($chave, $valor);
            }
            $this->seed(DatabaseSeeder::class);
            $this->assertSame('professor', $this->autor->fresh()->role);
            $this->assertSame($senha, $this->autor->fresh()->password);

            $email = 'direcao-nova@example.test';
            $env->set('SEED_DIRECAO_EMAIL', $email);
            $env->set('SEED_DIRECAO_PASSWORD', 'abc12');
            $this->seed(DatabaseSeeder::class);
            $this->assertDatabaseMissing('users', ['email' => $email]);
            $env->set('SEED_DIRECAO_PASSWORD', 'abc123');
            $this->seed(DatabaseSeeder::class);
            $novaDirecao = User::where('email', $email)->firstOrFail();
            $this->assertSame(User::ROLE_DIRECAO, $novaDirecao->role);
            $this->assertTrue(Hash::check('abc123', $novaDirecao->password));
        } finally {
            foreach (array_keys($valores) as $chave) {
                $env->clear($chave);
            }
        }
    }

    public function test_cadastro_e_troca_de_senha_de_professor_exigem_seis_caracteres_e_confirmacao(): void
    {
        $this->app->setLocale('pt_BR');
        $this->actingAs($this->direcao);
        $cadastro = route('direcao.professores.create');
        $criar = route('direcao.professores.store');
        $dados = ['name' => 'Professor', 'email' => 'novo@example.test'];
        $curta = ['password' => '12345', 'password_confirmation' => '12345'];
        $mensagem = 'A senha deve conter pelo menos 6 caracteres.';

        $this->get($cadastro)->assertOk()->assertSee('minlength="6"', false);
        $this->from($cadastro)->post($criar, $dados + $curta)->assertSessionHasErrors(['password' => $mensagem]);
        $this->get($cadastro)->assertOk()->assertSee($mensagem)->assertDontSee('validation.min.string');
        $this->post($criar, $dados + ['password' => '123456', 'password_confirmation' => '654321'])
            ->assertSessionHasErrors(['password' => 'A confirmação da senha não confere.']);
        $this->post($criar, $dados + ['password' => '123456', 'password_confirmation' => '123456'])->assertSessionHasNoErrors();
        $professor = User::where('email', $dados['email'])->firstOrFail();
        $this->assertTrue(Hash::check('123456', $professor->password));

        $edicao = route('direcao.professores.edit', $professor);
        $atualizar = route('direcao.professores.update', $professor);
        $this->get($edicao)->assertOk()->assertSee('minlength="6"', false);
        $this->from($edicao)->put($atualizar, $dados + $curta)->assertSessionHasErrors(['password' => $mensagem]);
        $this->get($edicao)->assertOk()->assertSee($mensagem);
        $this->put($atualizar, $dados + ['password' => 'abcdef'])->assertSessionHasErrors('password');
        $this->put($atualizar, $dados + ['password' => ''])->assertSessionHasNoErrors();
        $this->assertSame($professor->password, $professor->fresh()->password);

        $this->put($atualizar, $dados + ['password' => 'áéíóúç', 'password_confirmation' => 'áéíóúç'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('áéíóúç', $professor->fresh()->password));
    }

    public function test_diligencia_recusa_e_acesso_por_curso_ou_atribuicao(): void
    {
        $hae = $this->hae('pendente');
        $coord = User::factory()->create(['role' => 'coordenador', 'curso' => Haes::CURSOS[0]]);
        $outro = User::factory()->create(['role' => 'coordenador', 'curso' => Haes::CURSOS[1]]);
        $this->actingAs($coord)->get(route('hae.show', $hae))->assertOk();
        $this->actingAs($outro)->get(route('hae.show', $hae))->assertForbidden();
        $hae->relatores()->attach($outro);
        $this->get(route('hae.show', $hae))->assertOk();
        $this->get(route('direcao.exportarcsv'))->assertForbidden();
        $this->actingAs($this->direcao)->post(route('direcao.decisao', $hae), ['acao' => 'diligencia', 'revisao_proposta' => $hae->fresh()->revisaoProposta()])->assertSessionHasNoErrors();
        $this->actingAs($this->autor)->put(route('hae.update', $hae), ['tipo_hae_id' => $this->tipo->id, 'edital' => 1,
            'titulo' => 'Revista', 'curso' => Haes::CURSOS[0], 'carga_horaria' => 4, 'resumo' => 'Síntese', 'justificativa' => 'Justificativa'])->assertSessionHasNoErrors();
        $this->assertSame('pendente', $hae->fresh()->status);
        $this->actingAs($this->direcao)->post(route('direcao.decisao', $hae), ['acao' => 'recusada', 'revisao_proposta' => $hae->fresh()->revisaoProposta()])->assertSessionHasNoErrors();
        $this->assertSame('recusada', $hae->fresh()->status);
        $this->assertEquals(0, Haes::totaisCarga()->first()->reservadas);
    }
}
