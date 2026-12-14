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

    public function test_completing_a_reservation_redirects_to_the_prefixed_homepage()
    {
        $user = new User();
        $user->user_type_id = 1;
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
        $this->assertSame('http://localhost/lia/frontend/public', $response->getTargetUrl());
    }
}
