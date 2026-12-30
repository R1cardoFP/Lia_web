<?php

namespace Tests\Feature;

use App\Http\Controllers\User\ReserveController;
use App\Models\User;
use App\Services\NodeApiClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Mockery;
use Tests\TestCase;

class ReserveRedirectTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        URL::forceRootUrl('http://localhost/lia/frontend/public');
    }

    public function test_starting_a_reservation_redirects_under_the_application_path()
    {
        $user = new User();
        $user->id = 7;
        $user->user_type_id = 1;
        Auth::login($user);

        $response = app(ReserveController::class)->create(Request::create('/reserve/create', 'POST', [
            'description' => 'Teste de reserva',
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-16',
            'ciclica_id' => 1,
        ]));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(
            'http://localhost/lia/frontend/public/reserve/info',
            $response->getTargetUrl()
        );
    }

    public function test_completing_a_reservation_redirects_to_the_prefixed_sent_page()
    {
        $user = new User();
        $user->phone = '912345678';
        $user->user_type_id = 1;
        $user->tipo_user = 1;
        $user->curso = 'ECGM';
        $user->n_aluno = 'A12345';
        $this->actingAs($user);

        $client = Mockery::mock(NodeApiClient::class);
        $client->shouldReceive('postAsUser')
            ->once()
            ->andReturn(['message' => 'Reserva concluída.']);
        $this->app->instance(NodeApiClient::class, $client);

        session()->put('reserve', [
            'description' => 'Teste de reserva',
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-16',
            'cost_center_id' => 1,
            'ciclica_id' => 1,
            'items' => [
                1 => ['id' => 1, 'quantity' => 1],
            ],
            'kits' => [],
        ]);

        $response = app(ReserveController::class)->confirmReserve();

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('http://localhost/lia/frontend/public/reserve/enviado', $response->getTargetUrl());
    }

    public function test_user_with_complete_profile_can_confirm_a_reservation()
    {
        $user = new User();
        $user->id = 8;
        $user->user_type_id = 4;
        $user->tipo_user = 1;
        $user->phone = '912345678';
        $user->curso = 'ECGM';
        $user->n_aluno = 'A12345';
        Auth::login($user);

        $client = Mockery::mock(NodeApiClient::class);
        $client->shouldReceive('postAsUser')
            ->once()
            ->with('reservas/criar', Mockery::type('array'), 60)
            ->andReturn(['message' => 'Reserva efetuada.']);
        $this->app->instance(NodeApiClient::class, $client);

        session()->put('reserve', [
            'description' => 'Reserva de teste',
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-16',
            'cost_center_id' => 1,
            'ciclica_id' => 1,
            'items' => [
                1 => ['id' => 1, 'quantity' => 1],
            ],
            'kits' => [],
        ]);

        $response = app(ReserveController::class)->confirmReserve(
            Request::create('/reserve/confirm', 'POST')
        );

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('http://localhost/lia/frontend/public/reserve/enviado', $response->getTargetUrl());
    }

    public function test_teacher_without_course_or_student_number_can_confirm_a_reservation()
    {
        $user = new User();
        $user->id = 11;
        $user->user_type_id = 4;
        $user->tipo_user = 2;
        $user->phone = '912345678';
        Auth::login($user);

        $client = Mockery::mock(NodeApiClient::class);
        $client->shouldReceive('postAsUser')
            ->once()
            ->with('reservas/criar', Mockery::type('array'), 60)
            ->andReturn(['message' => 'Reserva efetuada.']);
        $this->app->instance(NodeApiClient::class, $client);

        session()->put('reserve', [
            'description' => 'Aula prática',
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-16',
            'cost_center_id' => 1,
            'ciclica_id' => 1,
            'items' => [
                1 => ['id' => 1, 'quantity' => 1],
            ],
            'kits' => [],
        ]);

        $response = app(ReserveController::class)->confirmReserve(
            Request::create('/reserve/confirm', 'POST')
        );

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('http://localhost/lia/frontend/public/reserve/enviado', $response->getTargetUrl());
    }

    public function test_user_without_valid_phone_cannot_confirm_a_reservation()
    {
        $user = new User();
        $user->id = 9;
        $user->user_type_id = 4;
        $user->tipo_user = 1;
        $user->curso = 'ECGM';
        $user->n_aluno = 'A12345';
        Auth::login($user);

        $client = Mockery::mock(NodeApiClient::class);
        $client->shouldNotReceive('postAsUser');
        $this->app->instance(NodeApiClient::class, $client);

        session()->put('reserve', [
            'description' => 'Reserva de teste',
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-16',
            'cost_center_id' => 1,
            'ciclica_id' => 1,
            'items' => [
                1 => ['id' => 1, 'quantity' => 1],
            ],
            'kits' => [],
        ]);

        $response = app(ReserveController::class)->confirmReserve(
            Request::create('/reserve/confirm', 'POST')
        );

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(
            'http://localhost/lia/frontend/public/reserve',
            $response->getTargetUrl()
        );
        $this->assertSame(
            'Para confirmar uma reserva, complete os dados do seu perfil.',
            session('toast_error')
        );
    }

    public function test_reservation_page_guides_users_through_the_current_cart_workflow()
    {
        $user = new User();
        $user->id = 10;
        $user->user_type_id = 4;
        $user->tipo_user = 1;
        $user->phone = '912345678';
        Auth::login($user);

        $client = Mockery::mock(NodeApiClient::class);
        $client->shouldReceive('getAsUser')
            ->with('ciclicas')
            ->once()
            ->andReturn(['data' => []]);
        $client->shouldReceive('getAsUser')
            ->with('centros-custo')
            ->once()
            ->andReturn(['data' => []]);
        $client->shouldReceive('getCategories')
            ->once()
            ->andReturn(collect());
        $this->app->instance(NodeApiClient::class, $client);

        session()->put('reserve.items', [
            1 => ['id' => 1, 'name' => 'Câmara', 'price_day' => 4.99, 'quantity' => 1],
        ]);
        session()->put('reserve.kits', []);
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());

        $html = app(ReserveController::class)->index()->render();

        $this->assertStringContainsString('Atualiza o teu perfil', $html);
        $this->assertStringContainsString('curso, número de aluno/docente', $html);
        $this->assertRegExp('/id="confirm-reservation"[^>]*disabled>Confirmar reserva</', $html);
        $this->assertStringContainsString('Carrinho - Etapa 1/7', $html);
        $this->assertStringContainsString('Continuar - Etapa 7/7', $html);
        $this->assertStringContainsString('completa o teu perfil através do aviso apresentado', $html);
    }
}
