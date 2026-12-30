<?php

namespace Tests\Feature;

use App\Exceptions\NodeApiException;
use App\Models\User;
use App\Services\NodeApiClient;
use App\Services\PerfilReserva;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * O meu perfil, Editar perfil e Horários do técnico, sempre com a API simulada.
 */
class PerfilHorariosTest extends TestCase
{
    private $client;
    private $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = new User();
        $this->user->id = 7;
        $this->user->name = 'RicardoTeste';
        $this->user->email = 'teste@example.test';
        $this->user->user_type_id = 4;
        $this->user->tipo_user = 1;
        $this->user->phone = '912345678';
        $this->user->curso = 'ECGM';
        $this->user->n_aluno = '29734';
        $this->user->image = 'images/empty.png';
        $this->actingAs($this->user);

        $this->client = Mockery::mock(NodeApiClient::class);
        $this->app->instance(NodeApiClient::class, $this->client);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function reservas(array $estados)
    {
        $this->client->shouldReceive('getAsUser')->with('reservas/historico', [], 2)->andReturn(['data' => array_map(function ($estado) {
            return ['reserve_state_id' => $estado];
        }, $estados)]);
    }

    private function dados(array $mudar = [])
    {
        return $mudar + ['name' => 'Ana', 'phone' => '912345678', 'tipo_user' => '1', 'curso' => 'ECGM', 'n_aluno' => '29734'];
    }

    private function guarda(array $dados)
    {
        return $this->from(route('perfil.edit'))->put(route('perfil.update'), $dados);
    }

    public function test_todos_os_estados_contam_num_dos_grupos()
    {
        // 99 é um estado que ainda não existe
        $this->reservas([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 99]);

        $this->get(route('perfil.index'))->assertOk()->assertViewHas('contagens', [
            'pendentes' => 1, 'curso' => 4, 'concluidas' => 4, 'canceladas' => 2,
        ])->assertSee('Em curso')->assertSee('Aluno de ECGM · n.º 29734')->assertSee('>RT</span>');
    }

    public function test_perfil_abre_sem_numeros_se_a_api_falhar()
    {
        $this->client->shouldReceive('getAsUser')->with('reservas/historico', [], 2)->once()->andThrow(new RuntimeException('A API Node não respondeu'));

        $this->get(route('perfil.index'))->assertOk()->assertSee('Dados da conta')->assertDontSee('lia-numeros');
    }

    public function test_ligacoes_do_perfil_seguem_o_tipo_de_acesso()
    {
        $this->reservas([]);
        // [vê o posto, vê a administração]
        $acessos = [1 => [false, true], 2 => [false, true], 3 => [false, false], 4 => [false, false], 5 => [true, false], 6 => [false, false]];
        foreach ($acessos as $acesso => [$posto, $admin]) {
            $this->user->user_type_id = $acesso;
            $html = $this->get(route('perfil.index'))->assertOk()->getContent();
            $lado = substr($html, strpos($html, 'lia-perfil-lado'));
            $this->assertSame($posto, strpos($lado, 'O meu posto no LIA') !== false, "Posto, acesso $acesso");
            $this->assertSame($admin, strpos($lado, 'Administração') !== false, "Administração, acesso $acesso");
        }
    }

    public function test_email_fotografia_curso_e_numero_so_quando_fazem_sentido()
    {
        $this->reservas([]);
        $this->user->curso = null;
        $this->user->n_aluno = '';
        $this->get(route('perfil.index'))->assertSee('Verificar email')->assertDontSee('<dt>Curso</dt>')->assertDontSee('<dt>Número</dt>');

        $this->user->email_verified_at = now();
        $this->user->image = 'images/lia/tripe.jpg';
        $this->get(route('perfil.index'))->assertSee('Email verificado')->assertDontSee('Verificar email')
            ->assertSee('images/lia/tripe.jpg')->assertDontSee('>RT</span>');
    }

    public function test_editar_perfil_abre_sem_pedir_nada_a_api()
    {
        // O cliente simulado dá erro a qualquer pedido que não esteja previsto
        $this->get(route('perfil.edit'))->assertOk()->assertSee('Para poderes reservar')->assertSee('value="RicardoTeste"');
    }

    public function test_inicio_e_catalogo_pedem_as_categorias_uma_vez()
    {
        $this->client->shouldReceive('getCategories')->twice()->andReturn(collect([
            (object) ['id' => 3, 'description' => 'Categoria de teste', 'image' => 'images/default.png'],
        ]));

        $this->get(route('home'))->assertOk();
        $this->get(route('catalogo'))->assertOk()->assertSee('Categoria de teste');
    }

    public function test_sem_tipo_de_utilizador_nao_chama_a_api()
    {
        $this->client->shouldNotReceive('postMultipartAsUser');

        foreach (['', '9', null] as $tipo) {
            $this->guarda($this->dados(['name' => '', 'curso' => 'Design', 'tipo_user' => $tipo]))
                ->assertRedirect(route('perfil.edit'))->assertSessionHasErrors('tipo_user');
        }
        $dados = $this->dados(['name' => '', 'curso' => 'Design']);
        unset($dados['tipo_user']);
        $this->guarda($dados)->assertSessionHasErrors('tipo_user');

        $this->get(route('perfil.edit'))->assertSee('id="tipo_user-nota"')->assertSee('Escolhe o tipo de utilizador.')->assertSee('value="Design"');
    }

    public function test_quem_nao_e_aluno_guarda_sem_curso_nem_numero()
    {
        $this->client->shouldReceive('postMultipartAsUser')->once()
            ->with('perfil/edit', ['name' => 'Ana', 'phone' => '912345678', 'tipo_user' => '2', 'curso' => '', 'n_aluno' => ''], [])
            ->andReturn(['status' => 'success']);

        $this->guarda($this->dados(['tipo_user' => '2', 'curso' => '', 'n_aluno' => '']))
            ->assertRedirect(route('perfil.index'))->assertSessionHasNoErrors();
    }

    public function test_depois_de_um_erro_mantem_o_que_foi_escrito()
    {
        $this->client->shouldReceive('postMultipartAsUser')->once()
            ->andThrow(new NodeApiException('Erro', 422, ['phone' => ['O número de telemóvel deve conter exatamente 9 dígitos!']]));

        $this->guarda($this->dados(['name' => 'Outro nome', 'phone' => '91', 'tipo_user' => '3', 'curso' => '']))->assertRedirect(route('perfil.edit'));

        $html = $this->get(route('perfil.edit'))->assertOk()
            ->assertSee('value="Outro nome"')->assertSee('value="91"')->assertSee('deve conter exatamente 9 dígitos!')
            ->assertDontSee('value="ECGM"')->getContent();
        $this->assertMatches('/<option value="3" selected>/', $html);
        $this->assertMatches('/<input id="phone" name="phone" type="text"[^>]*inputmode="numeric" maxlength="9"/s', $html);
    }

    public function test_fotografia_grande_demais_tem_a_mensagem_em_portugues()
    {
        $this->client->shouldReceive('postMultipartAsUser')->once()
            ->andThrow(new NodeApiException('File too large', 413, ['image' => ['File too large']]));

        $this->guarda($this->dados(['image' => UploadedFile::fake()->create('foto.jpg', 10)]))
            ->assertSessionHasErrors(['image' => 'A fotografia não pode ter mais de 5 MB.']);
    }

    public function test_regras_para_poder_reservar()
    {
        $this->assertTrue(PerfilReserva::completo($this->user));

        // [campo, valor, pode reservar]
        foreach ([
            ['phone', '91234567', false], ['phone', ' 912345678 ', true], ['tipo_user', null, false], ['tipo_user', '5', false],
            ['curso', ' ', false], ['n_aluno', null, false], ['user_type_id', 6, false],
        ] as [$campo, $valor, $pode]) {
            $user = clone $this->user;
            $user->$campo = $valor;
            $this->assertSame($pode, PerfilReserva::completo($user), $campo . ': ' . var_export($valor, true));
        }

        $docente = clone $this->user;
        $docente->tipo_user = 2;
        $docente->curso = $docente->n_aluno = null;
        $this->assertTrue(PerfilReserva::completo($docente));
    }

    private function horarios($mes, $ano, array $linhas)
    {
        $this->client->shouldReceive('getAsUser')->with('disponibilidade', ['month' => $mes, 'year' => $ano])->andReturn(['data' => array_map(function ($linha) {
            return ['data' => $linha[0], 'descricao' => $linha[1]];
        }, $linhas)]);
    }

    public function test_horarios_com_varios_no_mesmo_dia_e_sem_correr_codigo()
    {
        Carbon::setTestNow('2027-01-12 10:00:00');
        $this->horarios(1, 2027, [
            ['2027-01-11', 'Horário que já passou'],
            ['2027-01-18', '10:00 - 12:00'],
            ['2027-01-18', '<img src=x onerror=alert(1)>'],
            ['2027-01-20', '14:30 - 16:30'],
        ]);

        $html = $this->get(route('disponibilidade.index'))->assertOk()
            ->assertSee('Janeiro 2027')->assertSee('10:00 - 12:00')->assertSee('14:30 - 16:30')
            ->assertSee('&lt;img src=x onerror=alert(1)&gt;')->assertDontSee('<img src=x')->assertDontSee('Horário que já passou')
            ->assertViewHas('vazios', 4) // 1 de janeiro de 2027 é sexta-feira
            ->assertViewHas('escolhido', '2027-01-18')
            ->assertSee('Segunda-feira, 11 de janeiro, já passou')
            ->assertSee(route('disponibilidade.previous', [1, 2027]))->assertSee(route('disponibilidade.next', [1, 2027]))
            ->getContent();
        $this->assertSame(31, substr_count($html, 'class="lia-dia '));
        $this->assertSame(11, substr_count($html, 'já passou"'));
    }

    public function test_horario_de_hoje_aparece_escolhido()
    {
        Carbon::setTestNow('2027-01-18 10:00:00');
        $this->horarios(1, 2027, [['2027-01-18', '10:00 - 12:00'], ['2027-01-20', '14:30 - 16:30']]);

        $this->get(route('disponibilidade.index'))->assertViewHas('escolhido', '2027-01-18')->assertSee('aria-current="date"');
    }

    public function test_meses_sem_horarios()
    {
        Carbon::setTestNow('2027-01-30 10:00:00');
        $this->horarios(2, 2027, []);
        $this->horarios(1, 2027, [['2027-01-11', '10:00 - 12:00']]);
        $this->horarios(12, 2026, []);

        $this->get(route('disponibilidade.next', [1, 2027]))->assertOk()->assertSee('Ainda não há horários do técnico para fevereiro 2027.')->assertDontSee('Dias com horário');
        $this->get(route('disponibilidade.index'))->assertOk()->assertSee('Sem mais horários este mês');
        $this->get(route('disponibilidade.previous', [1, 2027]))->assertOk()->assertSee('Dezembro 2026')->assertSee('Este mês já passou');
    }

    private function assertMatches($padrao, $texto)
    {
        $this->assertSame(1, preg_match($padrao, $texto), $padrao);
    }
}
