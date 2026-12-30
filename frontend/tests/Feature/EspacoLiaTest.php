<?php

namespace Tests\Feature;

use App\Exceptions\NodeApiException;
use App\Models\User;
use App\Services\NodeApiClient;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * Sala, reservar posto, calendário e o meu posto, sempre com a API simulada.
 */
class EspacoLiaTest extends TestCase
{
    private $client;
    private $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-10 12:00:00');

        $this->user = new User();
        $this->user->id = 7;
        $this->user->name = 'Orientador de teste';
        $this->user->user_type_id = 3;
        $this->actingAs($this->user);

        $this->client = Mockery::mock(NodeApiClient::class);
        $this->app->instance(NodeApiClient::class, $this->client);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function detalhe(array $mudar = [])
    {
        return ['data' => $mudar + [
            'space' => ['id' => 17, 'space_code' => 4, 'description' => 'Posto de teste', 'cost' => 1025, 'pc' => 'iMac', 'teclado' => null, 'rato' => 'Rato A'],
            'itens' => [['description' => '<b>Mesa</b>', 'lia_code' => 'LIA-1']],
            'costCenters' => [['id' => 1, 'name' => 'Sem Centro'], ['id' => 21, 'name' => 'ECGM']],
            'bolseiroUsers' => [['id' => 50, 'name' => 'Ana', 'email' => 'ana@example.test'], ['id' => 51, 'name' => 'Rui', 'email' => 'rui@example.test']],
        ]];
    }

    private function abre($resposta, $query = 'spaceID=4&start_date=2027-01-11&end_date=2027-01-15')
    {
        $this->client->shouldReceive('getAsUser')->with('lia-space/detalhe/4')->andReturn($resposta);

        return $this->get('/lia-space/reserve?' . $query);
    }

    private function envia(array $mudar = [])
    {
        return $this->from('/lia-space/reserve?spaceID=4')->post(route('space.reserve', 17), $mudar + [
            'description' => 'Projeto', 'start_date' => '2027-01-11', 'end_date' => '2027-01-15',
            'cost_center_id' => '21', 'occupant_id' => '51', 'occupant_email' => '',
        ]);
    }

    public function test_quem_entra_em_cada_pagina()
    {
        foreach ([1 => 200, 3 => 200, 2 => 302, 4 => 302, 5 => 302, 6 => 302] as $tipo => $estado) {
            $this->user->user_type_id = $tipo;
            $this->get('/lia-space')->assertStatus($estado);
            $this->get('/lia-space/callendar')->assertStatus($estado);
        }
        $this->user->user_type_id = 5;
        $this->get('/lia-space')->assertRedirect(route('space.meu-posto'));
    }

    public function test_sala_tem_os_oito_botoes_e_nao_usa_rotas_da_administracao()
    {
        $html = $this->get('/lia-space')->assertOk()->assertSee('js/lia-sala.js')->assertSee('min="2027-01-10"')->getContent();
        $this->assertSame(8, substr_count($html, 'data-posto="'));
        $this->assertStringNotContains('/admin/lia-space', $html);
    }

    public function test_hoje_e_o_dia_de_lisboa()
    {
        // Em Lisboa já é dia 2, em UTC ainda é dia 1
        Carbon::setTestNow('2027-07-01 23:30:00');
        $this->get('/lia-space')->assertSee('min="2027-07-02"');

        $this->client->shouldNotReceive('postAsUser');
        $this->envia(['start_date' => '2027-07-01', 'end_date' => '2027-07-03'])->assertSessionHasErrors('start_date');
    }

    public function test_reservar_abre_com_o_posto_as_datas_e_o_equipamento()
    {
        $this->abre($this->detalhe())->assertOk()->assertSee('Reservar posto 4')
            ->assertSee('value="2027-01-11"')->assertSee('value="2027-01-15"')->assertSee('min="2027-01-10"')
            ->assertSee('1.025,00 € por dia')->assertSee('Não indicado')->assertSee('LIA-1')
            ->assertSee('&lt;b&gt;Mesa&lt;/b&gt;')->assertDontSee('<b>Mesa</b>')
            ->assertSee('Rui (rui@example.test)')->assertSee('Ou email de um novo utilizador')->assertSee('enviado um convite')
            ->assertSee('a reserva fica nessa conta e não é enviado convite')->assertSee('O meu perfil → O meu posto no LIA');
    }

    public function test_datas_passadas_ou_estranhas_no_endereco_comecam_hoje()
    {
        foreach (['start_date=2026-12-01&end_date=2026-12-05', 'start_date=ontem&end_date[]=x', 'start_date=2027-02-31', ''] as $datas) {
            $html = $this->abre($this->detalhe(), 'spaceID=4&' . $datas)->assertOk()->getContent();
            $this->assertSame(2, substr_count($html, 'value="2027-01-10"'), $datas);
        }
    }

    public function test_sem_equipamento_nem_bolseiros_a_pagina_abre()
    {
        $detalhe = $this->detalhe(['space' => ['id' => 17, 'space_code' => 4, 'cost' => 25], 'itens' => [], 'bolseiroUsers' => []]);
        $this->abre($detalhe)->assertOk()->assertSee('ainda não tem equipamento registado')
            ->assertDontSee('name="occupant_id"')->assertSee('Email do utilizador do posto');
    }

    public function test_posto_inexistente_ou_inativo_mostra_uma_mensagem()
    {
        $this->abre($this->detalhe(['space' => null]))->assertOk()->assertSee('Este posto não está disponível')->assertDontSee('confirmForm');
        foreach (['', '?spaceID=', '?spaceID=abc', '?spaceID[]=4'] as $query) {
            $this->get('/lia-space/reserve' . $query)->assertOk()->assertSee('Este posto não está disponível');
        }
    }

    public function test_reservar_com_a_api_em_baixo_mostra_uma_mensagem()
    {
        $this->client->shouldReceive('getAsUser')->andThrow(new RuntimeException('segredo'));
        $this->get('/lia-space/reserve?spaceID=4')->assertOk()->assertSee('Não foi possível abrir este posto')->assertDontSee('segredo');
    }

    public function test_reserva_com_utilizador_da_lista_ou_com_email()
    {
        $this->client->shouldReceive('postAsUser')->once()->with('lia-space/reservar/17', [
            'description' => 'Projeto', 'start_date' => '2027-01-11', 'end_date' => '2027-01-15', 'cost_center_id' => '21',
            'occupant_id' => '51', 'occupant_email' => null, 'origin' => 'user',
        ])->andReturn(['status' => 'success']);
        $this->envia()->assertRedirect('/lia-space')->assertSessionHasNoErrors();

        $this->client->shouldReceive('postAsUser')->once()->with('lia-space/reservar/17', [
            'description' => 'Projeto', 'start_date' => '2027-01-10', 'end_date' => '2027-01-10', 'cost_center_id' => '21',
            'occupant_id' => null, 'occupant_email' => 'novo@example.test', 'origin' => 'user',
        ])->andReturn(['status' => 'success']);
        $this->envia(['start_date' => '2027-01-10', 'end_date' => '2027-01-10', 'occupant_id' => '', 'occupant_email' => ' novo@example.test '])
            ->assertRedirect('/lia-space')->assertSessionHasNoErrors();
    }

    public function test_dados_errados_nao_chegam_a_api()
    {
        $this->client->shouldNotReceive('postAsUser');
        $casos = [
            'occupant_id' => ['occupant_id' => '', 'occupant_email' => ''],
            'occupant_email' => ['occupant_email' => 'isto não é um email'],
            'start_date' => ['start_date' => '2027-01-09'],
            'end_date' => ['end_date' => '2027-01-10'],
            'description' => ['description' => ''],
            'cost_center_id' => ['cost_center_id' => ''],
        ];
        foreach ($casos as $campo => $mudar) {
            $this->envia($mudar)->assertRedirect('/lia-space/reserve?spaceID=4');
            $this->assertSame([$campo], array_keys(session('errors')->getMessages()));
        }
        $this->envia(['start_date' => '', 'end_date' => ''])->assertSessionHasErrors(['start_date', 'end_date']);
    }

    public function test_depois_de_um_erro_da_api_mantem_o_que_foi_escrito()
    {
        $this->client->shouldReceive('postAsUser')->once()->andThrow(new NodeApiException('O posto já está reservado para o período selecionado.', 409));
        $this->envia(['description' => 'Motivo escrito', 'start_date' => '2027-01-20', 'end_date' => '2027-01-22', 'occupant_email' => 'novo@example.test'])
            ->assertRedirect('/lia-space/reserve?spaceID=4');

        $html = $this->abre($this->detalhe(), 'spaceID=4')->assertSee('O posto já está reservado para o período selecionado.')
            ->assertSee('value="Motivo escrito"')->assertSee('value="2027-01-20"')->assertSee('value="2027-01-22"')
            ->assertSee('value="novo@example.test"')->getContent();
        $this->assertRegExp('/value="21" selected/', $html);
        $this->assertRegExp('/value="51" selected/', $html);
    }

    public function test_sem_resposta_da_api_avisa_para_ver_o_calendario()
    {
        foreach ([new RuntimeException('segredo'), new NodeApiException('segredo', 500)] as $erro) {
            $this->client->shouldReceive('postAsUser')->once()->andThrow($erro);
            $this->envia()->assertRedirect('/lia-space/reserve?spaceID=4');
            $this->assertStringContains('vê no calendário', session('errors')->first('reserva'));
        }
    }

    public function test_reservas_do_calendario_trazem_o_numero_do_posto()
    {
        $this->client->shouldReceive('getAsUser')->with('lia-space/reservas', [])->andReturn(['data' => ['reservas' => [
            ['id' => 1, 'space_code' => 4, 'description' => 'Aulas', 'start_date' => '2027-01-18', 'end_date' => '2027-01-29', 'occupant_id' => 5, 'occupant_name' => 'Ana', 'occupant_email' => 'ana@example.test'],
        ]]]);
        $this->getJson('/lia-space/reservas')->assertOk()->assertJsonFragment(['space_code' => 4, 'title' => 'Aulas', 'end' => '2027-01-29', 'bolseiro' => 'Ana']);
    }

    public function test_postos_com_a_api_em_baixo_respondem_em_json()
    {
        $this->client->shouldReceive('getAsUser')->andThrow(new RuntimeException('A API Node não respondeu'));
        $this->getJson('/lia-space/postos')->assertStatus(500)->assertJsonStructure(['message']);
    }

    public function test_calendario_abre_com_o_dia_de_hoje()
    {
        $this->get('/lia-space/callendar')->assertOk()->assertSee('data-hoje="2027-01-10"')->assertSee('Ver postos no dia')->assertDontSee('fullcalendar');
    }

    private function meuPosto(array $data)
    {
        $this->user->user_type_id = 5;
        $this->client->shouldReceive('getAsUser')->with('lia-space/meu-posto')->andReturn(['data' => $data]);

        return $this->get(route('space.meu-posto'))->assertOk();
    }

    private function atribuicao($id, $inicio, $fim, $ativo = false, array $mais = [])
    {
        return $mais + ['id' => $id, 'space_code' => 3, 'description' => 'Motivo ' . $id, 'start_date' => $inicio, 'end_date' => $fim,
            'cost_center_name' => 'ECGM', 'pc' => null, 'teclado' => null, 'rato' => null, 'ativo' => $ativo];
    }

    public function test_meu_posto_mostra_o_atual_uma_vez_e_o_estado_dos_outros()
    {
        $atual = $this->atribuicao(3, '2026-12-14', '2027-01-31', true, ['pc' => 'iMac']);
        $html = $this->meuPosto(['posto_atual' => $atual, 'historico' => [
            $this->atribuicao(4, '2027-02-01', '2027-02-05'), $atual,
            $this->atribuicao(2, '2026-10-01', '2026-11-30', false, ['space_code' => null, 'cost_center_name' => null]),
        ]])->assertSee('14/12/2026')->assertSee('31/01/2027')->assertSee('30/11/2026')->assertSee('iMac')->assertSee('Não indicado')
            ->assertSee('Por começar')->assertSee('Terminado')->assertSee('Outros postos')->assertSee('Posto sem número')->getContent();
        $this->assertSame(1, substr_count($html, 'Motivo 3'));
    }

    public function test_meu_posto_sem_posto_sem_historico_e_sem_equipamento()
    {
        $this->meuPosto(['posto_atual' => null, 'historico' => []])
            ->assertSee('Não tens nenhum posto atribuído')->assertSee('Ainda não tiveste outros postos');
    }

    public function test_meu_posto_abre_a_todos_os_tipos_e_no_menu_so_aparece_aos_bolseiros()
    {
        $atual = $this->atribuicao(3, '2026-12-14', '2027-01-31', true);
        $this->client->shouldReceive('getAsUser')->with('lia-space/meu-posto')->times(6)->andReturn(['data' => ['posto_atual' => $atual, 'historico' => [$atual]]]);
        foreach ([1, 2, 3, 4, 5, 6] as $tipo) {
            $this->user->user_type_id = $tipo;
            $html = $this->get(route('space.meu-posto'))->assertOk()->assertSee('Motivo 3')->getContent();
            $menu = substr($html, 0, strpos($html, 'id="conteudo"'));
            $this->assertSame($tipo === 5, strpos($menu, 'href="' . route('space.meu-posto') . '"') !== false, "Menu, tipo $tipo");
        }
    }

    public function test_meu_posto_pede_sessao()
    {
        Auth::logout();
        $this->client->shouldNotReceive('getAsUser');
        $this->get(route('space.meu-posto'))->assertRedirect(route('login'));
    }

    public function test_meu_posto_sem_equipamento_registado()
    {
        $atual = $this->atribuicao(3, '2026-12-14', '2027-01-31', true);
        $this->meuPosto(['posto_atual' => $atual, 'historico' => [$atual]])->assertSee('ainda não tem equipamento registado')->assertSee('Postos anteriores');
    }

    public function test_meu_posto_com_a_api_a_falhar_fica_na_pagina()
    {
        $this->user->user_type_id = 5;
        foreach ([new NodeApiException("Unknown column 'ls.pc'", 500), new RuntimeException('segredo')] as $erro) {
            $this->client->shouldReceive('getAsUser')->once()->andThrow($erro);
            $this->get(route('space.meu-posto'))->assertOk()->assertSee('Não foi possível carregar o teu posto')
                ->assertDontSee('Unknown column')->assertDontSee('segredo')->assertDontSee('Não tens nenhum posto');
        }
    }

    public function test_migracao_do_equipamento_so_cria_o_que_falta_e_guarda_os_dados()
    {
        // Sempre numa base em memória, nunca na base de dados do site
        config(['database.default' => 'memoria', 'database.connections.memoria' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        Schema::create('lia_spaces', function ($table) {
            $table->bigIncrements('id');
            $table->string('teclado');
        });
        Schema::create('space_items', function ($table) {
            $table->bigIncrements('id');
            $table->string('description');
        });
        DB::table('lia_spaces')->insert(['teclado' => 'Apple']);
        DB::table('space_items')->insert(['description' => 'Mesa']);

        require_once database_path('migrations/2026_12_30_190000_add_equipment_to_lia_spaces_table.php');
        $migracao = new \AddEquipmentToLiaSpacesTable();
        $migracao->up();
        DB::table('space_items')->update(['lia_code' => 'LIA-1']);
        $migracao->up(); // com tudo criado, não faz nada
        $migracao->down(); // não apaga colunas

        $posto = DB::table('lia_spaces')->first();
        $this->assertSame(['Apple', null, null], [$posto->teclado, $posto->pc, $posto->rato]);
        $this->assertSame('LIA-1', DB::table('space_items')->first()->lia_code);

        DB::table('space_items')->insert(['description' => 'Sem código']);
        $this->assertNull(DB::table('space_items')->where('description', 'Sem código')->first()->lia_code);
    }

    // Os nomes destas funções mudam entre versões do PHPUnit
    private function assertStringContains($procura, $texto)
    {
        $this->assertTrue(strpos($texto, $procura) !== false, "Falta: $procura");
    }

    private function assertStringNotContains($procura, $texto)
    {
        $this->assertTrue(strpos($texto, $procura) === false, "Não devia ter: $procura");
    }
}
