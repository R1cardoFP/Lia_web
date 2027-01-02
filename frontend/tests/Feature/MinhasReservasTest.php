<?php

namespace Tests\Feature;

use App\Exceptions\NodeApiException;
use App\Models\User;
use App\Services\NodeApiClient;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * Carrinho, pedido enviado, lista e detalhe, sempre com a API simulada.
 */
class MinhasReservasTest extends TestCase
{
    private $client;

    protected function setUp(): void
    {
        parent::setUp();

        $user = new User();
        $user->id = 7;
        $user->name = 'Utilizador de teste';
        $user->user_type_id = 4;
        $user->tipo_user = 1;
        $user->phone = '912345678';
        $user->curso = 'ECGM';
        $user->n_aluno = 'A12345';
        $this->actingAs($user);

        $this->client = Mockery::mock(NodeApiClient::class);
        $this->app->instance(NodeApiClient::class, $this->client);
    }

    // Dois equipamentos e um kit, às quartas-feiras: 6, 13 e 20 de janeiro
    private function carrinho()
    {
        return [
            'description' => 'Projeto de teste',
            'start_date' => '2027-01-04',
            'end_date' => '2027-01-22',
            'cost_center_id' => 2,
            'ciclica_id' => 5,
            'items' => [
                1 => ['id' => 1, 'name' => 'Canon', 'price_day' => 12.0, 'image' => null, 'quantity' => 1],
                2 => ['id' => 2, 'name' => 'Unidade de flash', 'price_day' => 4.99, 'image' => null, 'quantity' => 2],
            ],
            'kits' => [
                1 => ['id' => 1, 'name' => 'Kit de vídeo', 'price_day' => 400.0, 'image' => null, 'quantity' => 1],
            ],
        ];
    }

    private function api($estado = 1, $descricao = 'Pendente', array $extra = [])
    {
        $base = [
            'id' => 321,
            'reserve_state_id' => $estado,
            'description' => 'Projeto de teste',
            'start_date' => '2027-01-04',
            'end_date' => '2027-01-22',
            'estimated_cost' => '1265.94',
            'ciclica_id' => 5,
        ];
        $this->client->shouldReceive('getAsUser')->with('reservas/historico')->andReturn(['data' => [$base + $extra + [
            'user_id' => 7,
            'cost_center_id' => 2,
            'created_at' => '2026-12-29 10:00:00',
            'delivery_date' => null,
            'return_date' => null,
            'reserve_state' => ['id' => $estado, 'description' => $descricao],
            'item_reserves' => [
                ['quantity' => 1, 'item' => ['id' => 1, 'nome' => 'Canon', 'image' => null, 'price_day' => '12.00']],
                ['quantity' => 2, 'item' => ['id' => 2, 'nome' => 'Unidade de flash', 'image' => null, 'price_day' => '4.99']],
            ],
            'kit_reserves' => [
                ['quantity' => 1, 'kit' => ['id' => 1, 'name' => 'Kit de vídeo', 'image' => null, 'price_day' => '400.00']],
            ],
        ]]]);
        $this->client->shouldReceive('getAsUser')->with('reservas/321')->andReturn(['data' => $base + [
            'estado' => $descricao,
            'cost_center' => ['id' => 2, 'name' => 'ECGM'],
            'itens' => [
                ['id' => 1, 'nome' => 'Canon', 'image' => null, 'quantidade' => 1, 'price_day' => '12.00'],
                ['id' => 2, 'nome' => 'Unidade de flash', 'image' => null, 'quantidade' => 2, 'price_day' => '4.99'],
            ],
            'kits' => [
                ['id' => 1, 'nome' => 'Kit de vídeo', 'image' => null, 'quantidade' => 1, 'price_day' => '400.00'],
            ],
        ]]);
        $this->listas();
    }

    private function listas()
    {
        $this->client->shouldReceive('getAsUser')->with('centros-custo')->andReturn(['data' => [['id' => 1, 'name' => 'Geral'], ['id' => 2, 'name' => 'ECGM']]]);
        $this->client->shouldReceive('getAsUser')->with('ciclicas')->andReturn(['data' => [['id' => 1, 'dia_semana' => 'Desligada'], ['id' => 5, 'dia_semana' => 'Quarta-Feira']]]);
    }

    public function test_confirmar_uma_vez_e_atualizar_a_pagina_nao_repete_o_pedido()
    {
        $this->client->shouldReceive('postAsUser')->once()->with('reservas/criar', Mockery::on(function ($dados) {
            return count($dados['items']) === 2 && count($dados['kits']) === 1 && $dados['ciclica_id'] === 5;
        }), 60)->andReturn(['message' => 'Reserva efetuada com sucesso!', 'reserva_id' => 321, 'warning' => 'O email não seguiu.']);
        $this->api();

        $this->withSession(['reserve' => $this->carrinho()])
            ->post(route('reserve.confirm'))
            ->assertRedirect(route('reserve.enviado'))
            ->assertSessionMissing('reserve');

        foreach ([1, 2] as $vez) {
            $this->get(route('reserve.enviado'))
                ->assertOk()
                ->assertSee('Reserva n.º 321')
                ->assertSee('O email não seguiu.')
                ->assertSee('Kit de vídeo, Canon e 2 × Unidade de flash')
                ->assertSee('ECGM')
                ->assertSee('3 dias, às quartas-feiras')
                ->assertSee('1.265,94 €');
        }
    }

    public function test_motivo_com_mudancas_de_linha_nao_passa_o_limite_da_base_de_dados()
    {
        $motivo = str_repeat('a', 100) . "\n" . str_repeat('b', 90); // 191, como conta o maxlength
        $this->client->shouldReceive('postAsUser')->once()->with('reservas/criar', Mockery::on(function ($dados) use ($motivo) {
            return $dados['description'] === $motivo;
        }), 60)->andReturn([]);

        $this->withSession(['reserve' => $this->carrinho()])
            ->post(route('reserve.confirm'), ['description' => str_replace("\n", "\r\n", $motivo)])
            ->assertRedirect(route('reserve.enviado'));
    }

    public function test_frase_do_centro_de_custos_so_aparece_quando_ha_centro()
    {
        $this->listas();

        $this->withSession(['reserve' => $this->carrinho()])->get(route('reserve.index'))
            ->assertSee('maxlength="191"')
            ->assertSee('<p id="summary-cost-center" >');

        $this->withSession(['reserve' => ['cost_center_id' => 1] + $this->carrinho()])->get(route('reserve.index'))
            ->assertSee('<p id="summary-cost-center" hidden>');
    }

    public function test_se_a_api_recusar_fica_no_carrinho_com_os_dados()
    {
        $this->client->shouldReceive('postAsUser')->once()->andThrow(new NodeApiException('Sem stock suficiente.', 422));

        $this->withSession(['reserve' => $this->carrinho()])
            ->post(route('reserve.confirm'))
            ->assertRedirect(route('reserve.index'))
            ->assertSessionHas('toast_error', 'Sem stock suficiente.')
            ->assertSessionHas('reserve.items.1.name', 'Canon')
            ->assertSessionHas('reserve.description', 'Projeto de teste')
            ->assertSessionMissing('reserva_enviada');
    }

    public function test_sem_numero_a_pagina_abre_com_os_dados_do_carrinho()
    {
        $this->client->shouldReceive('postAsUser')->once()->andReturn(['message' => 'Reserva efetuada com sucesso!']);
        $this->client->shouldNotReceive('getAsUser');

        $this->withSession(['reserve' => $this->carrinho()])->post(route('reserve.confirm'));

        $this->get(route('reserve.enviado'))
            ->assertOk()
            ->assertSee('Pedido enviado')
            ->assertSee('A tua reserva')
            ->assertDontSee('Reserva n.º')
            ->assertSee('1.265,94 €');
    }

    /**
     * @dataProvider falhasDepoisDeCriar
     */
    public function test_se_falhar_depois_de_criar_continua_a_dizer_que_foi_enviado($falha)
    {
        $this->client->shouldReceive('postAsUser')->once()->andReturn(['reserva_id' => 321]);
        if ($falha === 'resposta estranha') {
            $this->client->shouldReceive('getAsUser')->andReturn(['data' => [['id' => 321]]]);
        } else {
            $this->client->shouldReceive('getAsUser')->andThrow($falha);
        }

        $this->withSession(['reserve' => $this->carrinho()])->post(route('reserve.confirm'))->assertRedirect(route('reserve.enviado'));

        $this->get(route('reserve.enviado'))
            ->assertOk()
            ->assertSee('Pedido enviado')
            ->assertSee('Reserva n.º 321')
            ->assertSee('1.265,94 €');
    }

    public function falhasDepoisDeCriar()
    {
        return [
            'API em baixo' => [new RuntimeException('A API Node não respondeu.')],
            'erro da API' => [new NodeApiException('Erro interno.', 500)],
            'resposta estranha' => ['resposta estranha'],
        ];
    }

    public function test_pedido_enviado_sem_pedido_vai_para_as_minhas_reservas()
    {
        $this->get(route('reserve.enviado'))->assertRedirect(route('perfil.reserves'));
    }

    public function test_total_e_igual_no_carrinho_e_no_detalhe()
    {
        $this->api();

        // No carrinho, o total é o preço por dia vezes os dias contados no browser
        $html = $this->withSession(['reserve' => $this->carrinho()])->get(route('reserve.index'))->assertOk()->getContent();
        preg_match('/data-dia="([\d.]+)"/', $html, $dia);
        $this->assertSame('1.265,94', number_format($dia[1] * 3, 2, ',', '.'));

        $this->get(route('perfil.reserve', 321))
            ->assertOk()
            ->assertSee('1.265,94 €')
            ->assertSee('1.200,00 €')
            ->assertSee('36,00 €')
            ->assertSee('29,94 €')
            ->assertSee('Às quartas-feiras');
    }

    /**
     * @dataProvider estados
     */
    public function test_detalhe_mostra_o_estado_e_os_passos($id, $nome, $datas, $passos)
    {
        $this->api($id, $nome, $datas);

        $html = $this->get(route('perfil.reserve', 321))->assertOk()->assertSee($nome)->getContent();

        preg_match_all('/<li class="is-(\w+)"/', $html, $tipos);
        $this->assertSame($passos, $tipos[1]);
        $this->assertSame($id === 1, strpos($html, 'Cancelar pedido') !== false);
    }

    public function estados()
    {
        $entregue = ['delivery_date' => '2027-01-04'];
        $devolvida = $entregue + ['return_date' => '2027-01-22'];

        return [
            [1, 'Pendente', [], ['feito', 'atual', 'espera', 'espera']],
            [2, 'Autorizada', [], ['feito', 'feito', 'atual', 'espera']],
            [3, 'Não Autorizada', [], ['feito', 'erro', 'anulado', 'anulado']],
            [4, 'Em Atraso', $entregue, ['feito', 'feito', 'feito', 'erro']],
            [5, 'Concluída', $devolvida, ['feito', 'feito', 'feito', 'feito']],
            [6, 'Concluída Fora de Prazo', $devolvida, ['feito', 'feito', 'feito', 'aviso']],
            [7, 'Material Entregue ao Reservante', $entregue, ['feito', 'feito', 'feito', 'atual']],
            [8, 'Material Devolvido', $devolvida, ['feito', 'feito', 'feito', 'feito']],
            [9, 'Material Devolvido Fora do Prazo', $devolvida, ['feito', 'feito', 'feito', 'aviso']],
            [10, 'Cancelada', [], ['feito', 'erro', 'anulado', 'anulado']],
            'cancelada depois da entrega' => [10, 'Cancelada', $entregue, ['feito', 'feito', 'feito', 'erro']],
        ];
    }

    public function test_reserva_antiga_mostra_o_centro_que_ja_nao_esta_na_lista()
    {
        // O nome vem com a reserva: a lista de centros nem chega a ser pedida
        $this->client->shouldNotReceive('getAsUser')->with('centros-custo');
        $linha = ['id' => 321, 'reserve_state_id' => 5, 'description' => 'Antiga', 'start_date' => '2026-01-05', 'end_date' => '2026-01-06'];
        $this->client->shouldReceive('getAsUser')->with('reservas/historico')->andReturn(['data' => [$linha + ['cost_center_id' => 9]]]);
        $this->client->shouldReceive('getAsUser')->with('reservas/321')->andReturn(['data' => $linha + [
            'estado' => 'Concluída',
            'cost_center' => ['id' => 9, 'name' => 'Centro desativado'],
            'itens' => [],
            'kits' => [],
        ]]);

        $this->get(route('perfil.reserve', 321))->assertOk()->assertSee('Centro desativado');
    }

    public function test_reserva_de_outra_pessoa_da_pagina_nao_encontrada()
    {
        $this->client->shouldReceive('getAsUser')->with('reservas/historico')->andReturn(['data' => []]);
        $this->client->shouldReceive('getAsUser')->with('reservas/99')->andThrow(new NodeApiException('Reserva não encontrada.', 404));

        $this->get(route('perfil.reserve', 99))->assertNotFound();
    }

    public function test_lista_com_e_sem_reservas()
    {
        $this->client->shouldReceive('getAsUser')->with('reservas/historico')->once()->andReturn(['data' => []]);
        $this->get(route('perfil.reserves'))->assertOk()->assertSee('Ainda não tens reservas');

        $this->api();
        $this->get(route('perfil.reserves'))->assertOk()->assertSee('Kit de vídeo, Canon e 2 × Unidade de flash')->assertSee('04/01 a 22/01/2027');
    }

    public function test_carrinho_vazio_deixa_escolher_e_guardar_as_datas()
    {
        $this->listas();

        $this->get(route('reserve.index'))->assertOk()->assertSee('O carrinho está vazio')->assertSee('Guardar datas para filtrar');

        $this->post(route('reserve.create'), ['start_date' => '2027-01-04', 'end_date' => '2027-01-22', 'ciclica_id' => 5])
            ->assertRedirect(route('reserve.info'))
            ->assertSessionHas('reserve.start_date', '2027-01-04')
            ->assertSessionHas('reserve.ciclica_id', 5);

        $this->from(route('reserve.index'))->post(route('reserve.create'), ['start_date' => '', 'end_date' => '2027-01-22'])
            ->assertRedirect(route('reserve.index'))
            ->assertSessionHasErrors('start_date');
        $this->get(route('reserve.index'))->assertSee('id="start_date-nota"');
    }
}
