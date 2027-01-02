<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\NodeApiClient;
use Mockery;
use Tests\TestCase;

/**
 * Tirar de manutenção, listas em manutenção e pagar centros, sempre com a API simulada.
 */
class AdminManutencaoTest extends TestCase
{
    private $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Mockery::mock(NodeApiClient::class);
        $this->app->instance(NodeApiClient::class, $this->client);
        $this->entrar(1);
    }

    private function entrar($tipo)
    {
        $user = new User();
        $user->id = 7;
        $user->name = 'Conta de teste';
        $user->user_type_id = $tipo;
        $this->actingAs($user);
    }

    private function unidade($estado, $kit = null)
    {
        $item = ['id' => 3, 'nome' => 'Canon', 'model' => 'X1', 'image' => 'x.png', 'preco' => 10, 'price_day' => 2, 'quantity' => 1, 'acessorio' => null, 'observation' => null, 'itemCategorie' => null];
        $unidade = ['id' => 5, 'item_id' => 3, 'lia_code' => 'LIA-5', 'ipvc_ref' => 'R5', 'serial_number' => 'S5', 'data_aquisicao' => null, 'observacoes' => 'Lente riscada', 'item_unity_state_id' => $estado, 'item' => $item, 'kitUnity' => $kit, 'active_reservation_id' => null];
        $this->client->shouldReceive('getAsUser')->andReturn(['data' => ['unidade' => $unidade, 'item' => $item, 'unidadesDoItem' => [$unidade]]]);

        return $this->get(route('itens.show', 5))->assertOk();
    }

    private function kit($estado, array $estadosDosItens)
    {
        $itens = [];
        foreach ($estadosDosItens as $i => $estadoItem) {
            $itens[] = ['id' => $i + 1, 'lia_code' => 'EQ-' . ($i + 1), 'item_unity_state_id' => $estadoItem, 'observacoes' => null, 'item' => ['id' => 3, 'nome' => 'Canon', 'model' => 'X1', 'price_day' => 2], 'itemUnityState' => ['id' => $estadoItem, 'description' => $estadoItem === 4 ? 'manutencao' : 'ativo']];
        }
        $kit = ['id' => 2, 'name' => 'Kit de vídeo', 'description' => 'Teste', 'price' => 10, 'price_day' => 2, 'quantity' => 1, 'image' => null];
        $unidade = ['id' => 8, 'kit_id' => 2, 'lia_code' => 'KIT-8', 'ipvc_ref' => 'R8', 'observacoes' => 'Fecho partido', 'kit_unity_state_id' => $estado, 'kit' => $kit, 'itemUnities' => $itens, 'active_reservation_id' => null];
        $this->client->shouldReceive('getAsUser')->andReturn(['data' => ['unidade' => $unidade, 'kit' => $kit, 'unidadesDoKit' => [$unidade], 'itensLivres' => []]]);

        return $this->get(route('kits.show', 8))->assertOk();
    }

    public function test_unidade_so_tem_o_botao_quando_nao_esta_ativa()
    {
        $this->unidade(4)->assertSee('Tirar de manutenção')->assertDontSee('Tornar visível')->assertSee('Em manutenção</span>');
    }

    public function test_unidade_oculta_pode_ficar_visivel()
    {
        $this->unidade(2)->assertSee('Tornar visível')->assertDontSee('Tirar de manutenção');
    }

    public function test_unidade_ativa_nao_tem_botao()
    {
        $this->unidade(1)->assertDontSee('id="ativar-unidade"');
    }

    public function test_unidade_avisa_o_que_acontece_ao_kit()
    {
        $this->unidade(4, ['id' => 8, 'lia_code' => 'KIT-8', 'kit_unity_state_id' => 4, 'kit' => ['name' => 'Kit de vídeo']])
            ->assertSee('continua em manutenção');
    }

    public function test_kit_em_manutencao_com_tudo_ativo_fica_visivel()
    {
        $this->kit(4, [1, 1])->assertSee('Tirar de manutenção')->assertSee('volta a ficar visível')->assertDontSee('fica Oculto');
    }

    public function test_kit_em_manutencao_com_equipamento_por_reativar_avisa_que_fica_oculto()
    {
        $this->kit(4, [1, 4])
            ->assertSee('Tirar de manutenção')
            ->assertSee('mas fica Oculto, porque tem equipamentos por reativar: Canon (EQ-2)')
            ->assertDontSee('volta a ficar visível')
            ->assertDontSee('manutencao</span>');
    }

    public function test_kit_oculto_so_promete_ficar_visivel_quando_pode()
    {
        $this->kit(2, [1, 1])->assertSee('Tornar visível')->assertSee('volta a ficar visível');
    }

    public function test_kit_oculto_com_equipamento_por_reativar_mostra_a_nota_em_vez_do_botao()
    {
        $this->kit(2, [2, 1])
            ->assertDontSee('Tornar visível')
            ->assertDontSee('id="ativar-unidade"')
            ->assertSee('reativa primeiro: Canon (EQ-1)');
    }

    /**
     * @dataProvider contas
     */
    public function test_kits_em_manutencao_para_gestores_e_tecnicos($tipo)
    {
        $this->entrar($tipo);
        $linha = ['id' => 8, 'lia_code' => 'KIT-8', 'ipvc_ref' => 'R8', 'kit_unity_state_id' => 4, 'kit' => ['id' => 2, 'name' => 'Kit de vídeo', 'description' => 'Teste', 'price_day' => 2, 'image' => null]];
        $this->client->shouldReceive('getAsUser')->twice()
            ->with('admin/inventory/kit-unities', Mockery::on(function ($query) {
                return $query['state_id'] === 4;
            }))->andReturn(['data' => [$linha]]);

        $this->get('/admin/kit-unities/manutencao')->assertOk()
            ->assertSee('Em manutenção</span>')
            ->assertSee('Ver e reativar')
            ->assertSee('Kits em manutenção');
        $this->get('/admin/kit-unities/manutencao', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonFragment(['liaCode' => 'KIT-8']);
    }

    public function contas()
    {
        return ['gestor' => [1], 'técnico' => [2]];
    }

    public function test_equipamentos_em_manutencao_mostram_ver_e_reativar()
    {
        $this->client->shouldReceive('getAsUser')->andReturn(['data' => [[
            'id' => 5, 'lia_code' => 'LIA-5', 'ipvc_ref' => 'R5', 'item_unity_state_id' => 4,
            'itemUnityState' => ['id' => 4, 'description' => 'manutencao'],
            'item' => ['id' => 3, 'nome' => 'Canon', 'image' => null, 'price_day' => 2, 'itemCategorie' => null],
        ]]]);

        $this->get(route('itens.manutencao'))->assertOk()
            ->assertSee('Ver e reativar')
            ->assertSee('Em manutenção</span>')
            ->assertDontSee('manutencao</span>');
    }

    public function test_pagar_so_aparece_com_divida_e_pede_confirmacao()
    {
        $centro = ['active' => 1, 'total_cost' => '200.00'];
        $this->client->shouldReceive('getAsUser')->andReturn(['data' => [
            'centros' => [
                $centro + ['id' => 2, 'name' => 'Centro "A"', 'total_debt' => '1234.50'],
                $centro + ['id' => 3, 'name' => 'Centro B', 'total_debt' => '0.00'],
            ],
            'cost_center_user' => [],
            'users' => [],
        ]]);

        $this->get(route('centro.index'))->assertOk()
            ->assertSee(route('centro.pagar', 2))
            ->assertSee('do centro &quot;Centro &quot;A&quot;&quot;: 1.234,50 €?')
            ->assertDontSee(route('centro.pagar', 3));
    }
}
